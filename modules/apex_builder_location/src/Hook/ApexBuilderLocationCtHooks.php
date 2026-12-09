<?php

declare(strict_types=1);

namespace Drupal\apex_builder_location\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Locale\CountryManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;
use Drupal\views\ViewExecutableFactory;

/**
 * The location's look: templates, the tel link, the directions button.
 *
 * The phone and map fields are stored as plain strings and a link, so the
 * `tel:` link and the button are built here with `#type => link` (core filters
 * the URL), never as concatenated markup. A part the site builder turns off in
 * Manage display is not built (v2: the display decides, not the preprocess).
 */
final class ApexBuilderLocationCtHooks {

  /**
   * The view modes with a location template.
   */
  private const MODES = ['card', 'row', 'compact', 'full'];

  /**
   * The view that lists the next events at one location (its own config).
   */
  private const EVENTS_VIEW = 'apex_vl_location_events';

  /**
   * The display of that view the full page embeds.
   */
  private const EVENTS_DISPLAY = 'events_here';

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Locale\CountryManagerInterface $countryManager
   *   Turns the stored country code into its name.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the events view.
   * @param \Drupal\views\ViewExecutableFactory $viewExecutableFactory
   *   Runs it, to know whether there is anything to print.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Tells whether the event type is on the site.
   */
  public function __construct(
    private readonly CountryManagerInterface $countryManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ViewExecutableFactory $viewExecutableFactory,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Registers the four location templates.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions, based on the node hook.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (self::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_location'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Adds the location suggestion after the family one, so it wins.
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
    if ($node instanceof NodeInterface && $node->bundle() === 'apex_location' && in_array($mode, self::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_location';
    }
  }

  /**
   * Builds the phone link, the directions button and the country name.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    $mode = $variables['view_mode'] ?? '';
    if (!$node instanceof NodeInterface || $node->bundle() !== 'apex_location' || !in_array($mode, self::MODES, TRUE)) {
      return;
    }

    $content = $variables['content'] ?? [];

    $phone = [];
    $text = trim((string) $node->get('apex_location_phone')->value);
    // Digits and a leading plus only: the dialled number, not the formatting.
    $dial = preg_replace('/[^0-9+]/', '', $text);
    if (isset($content['apex_location_phone']) && $text !== '' && $dial !== '' && $dial !== NULL) {
      $phone = [
        '#type' => 'link',
        '#title' => $text,
        '#url' => Url::fromUri('tel:' . $dial),
      ];
    }

    // The button says what the editor typed as the link title; "Get directions"
    // only when there is none. The template adds the arrow and the class.
    $directions = [];
    $map = $node->get('apex_location_map_url')->first();
    if (isset($content['apex_location_map_url']) && $map instanceof LinkItemInterface && !$map->isEmpty()) {
      $title = trim((string) $map->get('title')->getValue());
      $directions = [
        'url' => $map->getUrl(),
        'label' => $title !== '' ? $title : new TranslatableMarkup('Get directions'),
      ];
    }

    // Only a code the country list names is printed, never the raw code: a
    // user-assigned code such as "ZZ" has no name in core's list. A site adds
    // its own names with hook_countries_alter(), which getList() runs.
    $country = '';
    $code = strtoupper(trim((string) $node->get('apex_location_address_country')->value));
    if ($code !== '' && isset($content['apex_location_address_country'])) {
      $countries = $this->countryManager->getList();
      $country = isset($countries[$code]) ? (string) $countries[$code] : '';
    }

    $variables['apex_ct_location'] = [
      'phone' => $phone,
      'directions' => $directions,
      'country' => $country,
      'events' => $mode === 'full' ? $this->events($node) : [],
    ];
  }

  /**
   * Builds the "Upcoming events here" list, or nothing when there is none.
   *
   * Only when the event type is on the site and its view exists. The view is
   * run once here so the heading never prints over an empty list; the render
   * element then carries the view's own cache metadata.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The location.
   *
   * @return array<string, mixed>
   *   A view render element, or an empty array.
   */
  private function events(NodeInterface $node): array {
    if ($node->isNew() || !$this->eventsAvailable()) {
      return [];
    }
    $view = $this->entityTypeManager->getStorage('view')->load(self::EVENTS_VIEW);
    if ($view === NULL) {
      return [];
    }
    $executable = $this->viewExecutableFactory->get($view);
    if (!$executable->setDisplay(self::EVENTS_DISPLAY) || !$executable->access(self::EVENTS_DISPLAY)) {
      return [];
    }
    $executable->setArguments([$node->id()]);
    $executable->execute();
    if ($executable->result === []) {
      return [];
    }
    return [
      '#type' => 'view',
      '#name' => self::EVENTS_VIEW,
      '#display_id' => self::EVENTS_DISPLAY,
      '#arguments' => [$node->id()],
    ];
  }

  /**
   * Whether the events list can exist on this site.
   *
   * @return bool
   *   TRUE when apex_builder_event is enabled.
   */
  private function eventsAvailable(): bool {
    return $this->moduleHandler->moduleExists('apex_builder_event');
  }

  /**
   * Attaches the location's own library.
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
    if ($entity instanceof NodeInterface && $entity->bundle() === 'apex_location' && in_array($view_mode, self::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_location/ct-location';
      if ($view_mode === 'full' && $this->eventsAvailable()) {
        // An empty events list prints nothing, so the page still has to learn
        // about a new event (tag) and about the one that has just passed (age).
        $build['#cache']['tags'] = Cache::mergeTags($build['#cache']['tags'] ?? [], ['node_list:apex_event']);
        $build['#cache']['max-age'] = Cache::mergeMaxAges($build['#cache']['max-age'] ?? Cache::PERMANENT, 3600);
      }
    }
  }

}
