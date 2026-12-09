<?php

declare(strict_types=1);

namespace Drupal\apex_builder_service\Hook;

use Drupal\apex_builder\Helper\CrossReferenceFieldWidgets;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Runtime-attaches apex_service's cross-type reference widget.
 *
 * The apex_service_provider field references apex_person (from
 * apex_builder_person). To keep the service form usable when
 * apex_builder_person is absent, apex_service_provider is omitted from the
 * stored form display and attached here only when its field instance exists.
 * See \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets.
 */
final class ApexBuilderServiceHooks {

  /**
   * Constructs an ApexBuilderServiceHooks.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Detects whether the cross-type reference field is installed.
   */
  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * Attaches the provider widget when apex_builder_person is installed.
   *
   * @param \Drupal\Core\Entity\Display\EntityFormDisplayInterface $display
   *   The form display being built.
   * @param array<string, mixed> $context
   *   Alter context with keys 'entity_type', 'bundle', and 'form_mode'.
   */
  #[Hook('entity_form_display_alter')]
  public function formDisplayAlter(EntityFormDisplayInterface $display, array $context): void {
    if ($context['entity_type'] !== 'node'
      || $context['bundle'] !== 'apex_service'
      || $context['form_mode'] !== 'default') {
      return;
    }

    CrossReferenceFieldWidgets::attachAvailable(
      $display,
      $this->entityFieldManager,
      'node',
      'apex_service',
      [
        'apex_service_provider' => [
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
      ],
    );
  }

}
