<?php

declare(strict_types=1);

namespace Drupal\apex_builder_event\Hook;

use Drupal\apex_builder_event\Helper\EventTileBuilder;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;

/**
 * The event's look: templates, the date tile, the venue and the two links.
 *
 * Core display config cannot draw a calendar tile, join a venue and its
 * address, or turn a link field into a button, so the event templates read the
 * variables built here. Everything is rendered through field formatters or
 * `#type => link`, never concatenated into markup. A part is built only when
 * its field is visible in the view mode's display, so Manage display stays the
 * site builder's switch.
 */
final class ApexBuilderEventCtHooks {

  use StringTranslationTrait;

  /**
   * The view modes with an event template.
   */
  private const MODES = ['card', 'row', 'compact', 'full'];

  /**
   * Statuses where the date is no longer true: no date status line.
   */
  private const DATE_VOID = ['postponed', 'canceled'];

  /**
   * Statuses where the Register button is kept (besides "scheduled").
   */
  private const REGISTER_KEPT = ['scheduled', 'rescheduled', 'moved_online'];

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly EventTileBuilder $tileBuilder,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Registers the four event templates.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions, based on the node hook.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (self::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_event'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Adds the event suggestion after the family one, so it wins.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter')]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if ($node instanceof NodeInterface && $node->bundle() === 'apex_event' && in_array($mode, self::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_event';
    }
  }

  /**
   * Builds the tile, the venue, the date status and the action links.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    $mode = $variables['view_mode'] ?? '';
    if (!$node instanceof NodeInterface || $node->bundle() !== 'apex_event' || !in_array($mode, self::MODES, TRUE)) {
      return;
    }
    $content = $variables['content'] ?? [];
    $status = (string) ($node->get('apex_event_status')->value ?? '');

    $event = [
      'status' => $status,
      'exceptional' => $status !== '' && $status !== 'scheduled',
      'tile' => $this->tile($node, $mode, isset($content['apex_event_start'])),
      'date_status' => [],
      'venue' => [],
      'register' => [],
      'online' => [],
      'online_primary' => FALSE,
    ];

    if ($mode === 'full') {
      if (!in_array($status, self::DATE_VOID, TRUE) && isset($content['apex_event_start']) && !$node->get('apex_event_start')->isEmpty()
        && $this->moduleHandler->moduleExists('apex_widgets')) {
        $event['date_status'] = $node->get('apex_event_start')->view(['type' => 'wg_date_status', 'label' => 'hidden']);
      }
      if (isset($content['apex_event_location'])) {
        $event['venue'] = $this->venue($node);
      }
      $registerField = $node->get('apex_event_register_url');
      $onlineField = $node->get('apex_event_online_url');
      $registerShown = isset($content['apex_event_register_url']) && !$registerField->isEmpty();
      $onlineShown = isset($content['apex_event_online_url']) && !$onlineField->isEmpty();
      $registerKept = $registerShown && in_array($status === '' ? 'scheduled' : $status, self::REGISTER_KEPT, TRUE);
      if ($registerKept) {
        $event['register'] = $this->link($registerField->first(), $this->t('Register'), ['button']);
      }
      if ($onlineShown) {
        // Online only: the stream link is the one action, so it is the button.
        $primary = $registerShown ? FALSE : TRUE;
        $event['online_primary'] = $primary;
        $event['online'] = $this->link($onlineField->first(), $this->t('Watch online'), $primary ? ['button'] : ['apex-ct-event__online']);
      }
    }

    // A start at midnight has no clock time: the event is a date only. The card
    // and row already show that date in the tile, so the clock line goes.
    if (in_array($mode, ['card', 'row'], TRUE) && $event['tile'] !== [] && $this->isDateOnly($node)) {
      unset($variables['content']['apex_event_start']);
    }

    $variables['apex_ct_event'] = $event;
  }

  /**
   * Attaches the event's own library.
   *
   * @param array<string, mixed> $build
   *   The node's render array, by reference.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node.
   * @param \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display
   *   The display being used.
   * @param string $view_mode
   *   The view mode.
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($entity instanceof NodeInterface && $entity->bundle() === 'apex_event' && in_array($view_mode, self::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_event/ct-event';
      // The tile and the status line show dates in the viewer's time zone.
      $build['#cache']['contexts'][] = 'timezone';
    }
  }

  /**
   * Tells whether the event starts at midnight in the viewer's time zone.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The event.
   *
   * @return bool
   *   TRUE when the start has no clock time worth printing.
   */
  private function isDateOnly(NodeInterface $node): bool {
    $start = $node->get('apex_event_start')->first();
    return $start instanceof DateTimeItem && $start->date !== NULL
      && $start->date->format('H:i', ['timezone' => date_default_timezone_get()]) === '00:00';
  }

  /**
   * Builds the date tile for the modes that show one.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The event.
   * @param string $mode
   *   The view mode.
   * @param bool $visible
   *   TRUE when the start field is visible in the display.
   *
   * @return array<string, string>
   *   The tile parts, or an empty array.
   */
  private function tile(NodeInterface $node, string $mode, bool $visible): array {
    if (!$visible || $mode === 'compact') {
      return [];
    }
    $start = $node->get('apex_event_start')->first();
    if (!$start instanceof DateTimeItem || $start->isEmpty() || $start->date === NULL) {
      return [];
    }
    $end = $node->get('apex_event_end')->first();
    $endStamp = $end instanceof DateTimeItem && !$end->isEmpty() && $end->date !== NULL ? $end->date->getTimestamp() : NULL;
    return $this->tileBuilder->build(
      $start->date->getTimestamp(),
      $mode === 'card' ? NULL : $endStamp,
      date_default_timezone_get(),
      $mode !== 'card',
      $mode === 'full',
    );
  }

  /**
   * Turns a link item into a render-array link.
   *
   * @param \Drupal\Core\Field\FieldItemInterface|null $item
   *   The link item.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $fallback
   *   The anchor text when the editor gave none.
   * @param list<string> $classes
   *   CSS classes for the anchor.
   *
   * @return array<string, mixed>
   *   A link render array, or an empty array when the item is empty.
   */
  private function link(mixed $item, mixed $fallback, array $classes): array {
    if (!$item instanceof LinkItemInterface || $item->isEmpty()) {
      return [];
    }
    $title = trim((string) $item->get('title')->getValue());
    return [
      '#type' => 'link',
      '#title' => $title !== '' ? $title : $fallback,
      '#url' => $item->getUrl(),
      '#attributes' => ['class' => $classes],
    ];
  }

  /**
   * The street, city, region and postal code of the referenced venue.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The event.
   *
   * @return array<string, mixed>
   *   Render arrays keyed street, city, region, postal; empty when there is no
   *   venue or the viewer may not see it. Carries the venue's cacheability.
   */
  private function venue(NodeInterface $node): array {
    $venue = $node->get('apex_event_location')->entity;
    if (!$venue instanceof NodeInterface) {
      return [];
    }
    $access = $venue->access('view', NULL, TRUE);
    $build = [];
    if ($access->isAllowed()) {
      foreach (['street', 'city', 'region', 'postal'] as $part) {
        $field = 'apex_location_address_' . $part;
        if ($venue->hasField($field) && !$venue->get($field)->isEmpty()) {
          $build[$part] = $venue->get($field)->view(['type' => 'string', 'label' => 'hidden']);
        }
      }
    }
    CacheableMetadata::createFromObject($access)->addCacheableDependency($venue)->applyTo($build);
    return $build;
  }

}
