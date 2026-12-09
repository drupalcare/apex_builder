<?php

declare(strict_types=1);

namespace Drupal\apex_builder_case_study\Hook;

use Drupal\apex_builder\Helper\CrossReferenceFieldWidgets;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Runtime-attaches apex_case_study's cross-type reference widgets.
 *
 * Three fields reference other content types: apex_author -> apex_person
 * (apex_builder_person), apex_case_study_services -> apex_service
 * (apex_builder_service), and apex_case_study_testimonial -> apex_testimonial
 * (apex_builder_testimonial). To keep the case study form usable when those
 * modules are absent, each widget is omitted from the stored form display and
 * attached here only when its field instance exists. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets.
 */
final class ApexBuilderCaseStudyHooks {

  /**
   * Constructs an ApexBuilderCaseStudyHooks.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Detects whether the cross-type reference fields are installed.
   */
  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * Attaches cross-type widgets when their target modules are installed.
   *
   * @param \Drupal\Core\Entity\Display\EntityFormDisplayInterface $display
   *   The form display being built.
   * @param array<string, mixed> $context
   *   Alter context with keys 'entity_type', 'bundle', and 'form_mode'.
   */
  #[Hook('entity_form_display_alter')]
  public function formDisplayAlter(EntityFormDisplayInterface $display, array $context): void {
    if ($context['entity_type'] !== 'node'
      || $context['bundle'] !== 'apex_case_study'
      || $context['form_mode'] !== 'default') {
      return;
    }

    CrossReferenceFieldWidgets::attachAvailable(
      $display,
      $this->entityFieldManager,
      'node',
      'apex_case_study',
      [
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
        'apex_case_study_services' => [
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
        'apex_case_study_testimonial' => [
          'type' => 'entity_reference_autocomplete',
          'weight' => 31,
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
