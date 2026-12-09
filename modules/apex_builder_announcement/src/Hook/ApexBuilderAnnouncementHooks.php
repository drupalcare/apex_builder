<?php

declare(strict_types=1);

namespace Drupal\apex_builder_announcement\Hook;

use Drupal\apex_builder\Helper\CrossReferenceFieldWidgets;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Runtime-attaches apex_announcement's cross-type reference widgets.
 *
 * Two announcement fields reference *another* content type: apex_author and
 * apex_announcement_contact both reference apex_person (from
 * apex_builder_person). To keep the announcement form usable when that target
 * module is absent, these widgets are omitted from the stored form display and
 * attached here only when their field instances exist. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets.
 */
final class ApexBuilderAnnouncementHooks {

  /**
   * Constructs an ApexBuilderAnnouncementHooks.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Detects whether the cross-type reference fields are installed.
   */
  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * Attaches announcement cross-type widgets when their targets are installed.
   *
   * @param \Drupal\Core\Entity\Display\EntityFormDisplayInterface $display
   *   The form display being built.
   * @param array<string, mixed> $context
   *   Alter context with keys 'entity_type', 'bundle', and 'form_mode'.
   */
  #[Hook('entity_form_display_alter')]
  public function formDisplayAlter(EntityFormDisplayInterface $display, array $context): void {
    if ($context['entity_type'] !== 'node'
      || $context['bundle'] !== 'apex_announcement'
      || $context['form_mode'] !== 'default') {
      return;
    }

    CrossReferenceFieldWidgets::attachAvailable(
      $display,
      $this->entityFieldManager,
      'node',
      'apex_announcement',
      [
        'apex_announcement_contact' => [
          'type' => 'entity_reference_autocomplete',
          'weight' => 20,
          'region' => 'content',
          'settings' => [
            'match_operator' => 'CONTAINS',
            'match_limit' => 10,
            'size' => 60,
            'placeholder' => '',
          ],
          'third_party_settings' => [],
        ],
        'apex_author' => [
          'type' => 'entity_reference_autocomplete',
          'weight' => 60,
          'region' => 'content',
          'settings' => [
            'match_operator' => 'CONTAINS',
            'match_limit' => 10,
            'size' => 60,
            'placeholder' => '',
          ],
          'third_party_settings' => [],
        ],
      ],
    );
  }

}
