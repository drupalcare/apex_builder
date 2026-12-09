<?php

declare(strict_types=1);

namespace Drupal\apex_builder_event\Hook;

use Drupal\apex_builder\Helper\CrossReferenceFieldWidgets;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Runtime-attaches apex_event's cross-type reference widgets.
 *
 * The apex_event_location field references apex_location (from
 * apex_builder_location); apex_event_organizer and apex_event_speakers
 * reference apex_person (from apex_builder_person). To keep the event form
 * usable when those modules are absent, these fields are omitted from the
 * stored form display and attached here only when their field instances exist.
 * See \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets.
 */
final class ApexBuilderEventHooks {

  /**
   * Constructs an ApexBuilderEventHooks.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Detects whether the cross-type reference fields are installed.
   */
  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * Attaches the event's cross-type widgets when their targets are installed.
   *
   * @param \Drupal\Core\Entity\Display\EntityFormDisplayInterface $display
   *   The form display being built.
   * @param array<string, mixed> $context
   *   Alter context with keys 'entity_type', 'bundle', and 'form_mode'.
   */
  #[Hook('entity_form_display_alter')]
  public function formDisplayAlter(EntityFormDisplayInterface $display, array $context): void {
    if ($context['entity_type'] !== 'node'
      || $context['bundle'] !== 'apex_event'
      || $context['form_mode'] !== 'default') {
      return;
    }

    CrossReferenceFieldWidgets::attachAvailable(
      $display,
      $this->entityFieldManager,
      'node',
      'apex_event',
      [
        'apex_event_location' => [
          'type' => 'entity_reference_autocomplete',
          'weight' => 30,
          'region' => 'content',
          'settings' => [
            'match_operator' => 'CONTAINS',
            'match_limit' => 10,
            'size' => 60,
            'placeholder' => '',
          ],
          'third_party_settings' => [],
        ],
        'apex_event_organizer' => [
          'type' => 'entity_reference_autocomplete',
          'weight' => 40,
          'region' => 'content',
          'settings' => [
            'match_operator' => 'CONTAINS',
            'match_limit' => 10,
            'size' => 60,
            'placeholder' => '',
          ],
          'third_party_settings' => [],
        ],
        'apex_event_speakers' => [
          'type' => 'entity_reference_autocomplete',
          'weight' => 41,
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
