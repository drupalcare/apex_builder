<?php

declare(strict_types=1);

namespace Drupal\apex_builder_announcement\Hook;

use Drupal\apex_builder\Helper\PersonLabel;
use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;

/**
 * The announcement's own templates and look, on top of the content-type family.
 *
 * Words-only card, the notice strip, the press aside and the expired state on
 * the full page cannot be expressed in display config, so the card, row and
 * full view modes use announcement templates. The compact mode uses the family
 * template. The full page also gets data the field formatters cannot give: the
 * contact person's role, email, phone and portrait (NEW 1b), the expired state
 * (NEW 2) and a file link that prints the description, type and size.
 *
 * @see \Drupal\apex_builder\Hook\ApexBuilderCtHooks
 */
final class ApexBuilderAnnouncementCtHooks {

  /**
   * The bundle these hooks serve.
   */
  private const BUNDLE = 'apex_announcement';

  /**
   * The view modes that have an announcement template in this module.
   */
  private const MODES = ['card', 'row', 'full'];

  /**
   * The priority list value that gets the notice and the card word.
   */
  private const HIGH_PRIORITY = 'high';

  /**
   * The theme hook of one attachment link (description, type and size).
   */
  private const FILE_HOOK = 'apex_ct_announcement_file';

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly PersonLabel $personLabel,
  ) {}

  /**
   * Registers the announcement templates.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (self::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_announcement'] = ['base hook' => 'node'];
    }
    $definitions[self::FILE_HOOK] = [
      'variables' => [
        'file' => NULL,
        'description' => NULL,
        'icon' => '',
      ],
      'template' => 'apex-ct-announcement-file',
    ];
    return $definitions;
  }

  /**
   * Makes the announcement template win over the family template.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter', order: Order::Last)]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if ($node instanceof NodeInterface
      && $node->bundle() === self::BUNDLE
      && in_array($mode, self::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_announcement';
    }
  }

  /**
   * Tells the templates and the CSS whether the priority is high.
   *
   * The list field prints no value class, so CSS cannot tell High from Medium
   * or Low; this adds one (family NEW). Medium and Low print nothing extra.
   * On the full page it also hands over the data computed in nodeView() and
   * gives each attachment link the download icon.
   *
   * It runs after the parent's preprocess, which provides the icon path data.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node', order: new OrderAfter(modules: ['apex_builder']))]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    $mode = $variables['view_mode'] ?? '';
    if (!$node instanceof NodeInterface
      || $node->bundle() !== self::BUNDLE
      || !in_array($mode, ApexBuilderCtHooks::MODES, TRUE)) {
      return;
    }
    $high = $node->hasField('apex_announcement_priority')
      && $node->get('apex_announcement_priority')->value === self::HIGH_PRIORITY;
    $variables['priority_high'] = $high;
    if ($high) {
      $variables['attributes']['class'][] = 'apex-ct-announcement--priority-high';
    }
    if ($mode !== 'full') {
      return;
    }
    $variables['ann'] = $variables['elements']['#apex_ct_announcement'] ?? [];
    $icon = $variables['apex_ct_icons']['download'] ?? '';
    foreach ($variables['content']['apex_announcement_attachments'] ?? [] as $delta => $item) {
      if (is_int($delta) && ($item['#theme'] ?? '') === self::FILE_HOOK) {
        $variables['content']['apex_announcement_attachments'][$delta]['#icon'] = $icon;
      }
    }
  }

  /**
   * Prepares the variables of one attachment link.
   *
   * The link text is the file description. Without one it is the file name
   * without its extension, underscores as spaces; the machine file name is
   * never printed as it is. Type and size follow, as text.
   *
   * @param array<string, mixed> $variables
   *   The template variables, by reference.
   */
  #[Hook('preprocess_' . self::FILE_HOOK)]
  public function preprocessFile(array &$variables): void {
    $file = $variables['file'] ?? NULL;
    if (!$file instanceof FileInterface) {
      $variables['url'] = '';
      return;
    }
    $filename = $file->getFilename() ?? '';
    $description = trim((string) ($variables['description'] ?? ''));
    $variables['url'] = $this->fileUrlGenerator->generateString($file->getFileUri() ?? '');
    $variables['label'] = $description !== ''
      ? $description
      : str_replace('_', ' ', pathinfo($filename, PATHINFO_FILENAME));
    $variables['type'] = strtoupper(pathinfo($filename, PATHINFO_EXTENSION));
    $variables['size'] = ByteSizeMarkup::create((int) $file->getSize());
  }

  /**
   * Attaches the announcement library next to the family library.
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
    if (!$entity instanceof NodeInterface
      || $entity->bundle() !== self::BUNDLE
      || !in_array($view_mode, ApexBuilderCtHooks::MODES, TRUE)) {
      return;
    }
    $build['#attached']['library'][] = 'apex_builder_announcement/announcement';
    if ($view_mode !== 'full') {
      return;
    }
    $cache = CacheableMetadata::createFromRenderArray($build);
    $data = ['expired' => FALSE, 'expires_label' => '', 'contact' => NULL];

    $expires = $this->expiry($entity);
    if ($expires !== NULL) {
      $left = $expires - $this->time->getRequestTime();
      $data['expired'] = $left <= 0;
      $data['expires_label'] = $this->dateFormatter->format($expires, 'apex_date_only');
      if ($left > 0) {
        // The page flips to its expired state without a cache clear.
        $cache->mergeCacheMaxAge($left);
      }
    }

    // The byline and contact labels are swapped to the short title by the
    // parent's ApexBuilderPersonLabelHooks (D14); only the contact card data
    // is built here.
    $contact = $this->personLabel->person($entity, 'apex_announcement_contact', $cache);
    if ($contact !== NULL) {
      $data['contact'] = $this->contactData($contact);
    }

    // Attachments print the description as link text, then type and size.
    foreach ($build['apex_announcement_attachments'] ?? [] as $delta => $item) {
      if (is_int($delta) && ($item['#theme'] ?? '') === 'file_link') {
        $build['apex_announcement_attachments'][$delta]['#theme'] = self::FILE_HOOK;
      }
    }

    $build['#apex_ct_announcement'] = $data;
    $cache->applyTo($build);
  }

  /**
   * The expiry moment as a timestamp, or NULL when none is set.
   */
  private function expiry(NodeInterface $node): ?int {
    $item = $node->get('apex_announcement_expires')->first();
    $date = $item?->get('date')->getValue();
    return is_object($date) && method_exists($date, 'getTimestamp') ? $date->getTimestamp() : NULL;
  }

  /**
   * The contact card data of a person (NEW 1b).
   *
   * @return array<string, mixed>
   *   Role, email, phone (each with a safe href) and the square portrait.
   */
  private function contactData(NodeInterface $person): array {
    $email = trim((string) ($person->get('apex_person_email')->value ?? ''));
    $phone = trim((string) ($person->get('apex_person_phone')->value ?? ''));
    $portrait = [];
    if (!$person->get('apex_featured_image')->isEmpty()) {
      $portrait = $person->get('apex_featured_image')->view([
        'label' => 'hidden',
        'type' => 'apex_responsive_image',
        'settings' => ['apex_responsive_image_mode' => 'apex_square', 'image_link' => ''],
      ]);
    }
    return [
      'role' => trim((string) ($person->get('apex_person_role')->value ?? '')),
      'email' => $email,
      'email_href' => $email === '' ? '' : UrlHelper::stripDangerousProtocols('mailto:' . $email),
      'phone' => $phone,
      'phone_href' => $phone === '' ? '' : 'tel:' . preg_replace('/[^0-9+]/', '', $phone),
      'portrait' => $portrait,
    ];
  }

}
