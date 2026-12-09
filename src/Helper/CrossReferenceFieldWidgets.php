<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Helper;

use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;

/**
 * Runtime-attaches cross-type reference widgets to a form display.
 *
 * APEX Builder content types reference *other* content types (an article's
 * author references a person, an event's location references a location, …).
 * If such a widget is baked into the stored form display, the display gains a
 * config dependency on the reference field, which in turn depends on the target
 * node type. Optional config installs all-or-nothing: installing
 * apex_builder_article without apex_builder_person would then drop the *entire*
 * article form display and leave the node form empty.
 *
 * To keep every content type fully usable on its own, each cross-type widget is
 * left OUT of the stored form display's `content` — and therefore out of its
 * config dependencies — and re-attached here, from
 * hook_entity_form_display_alter, only when the field instance actually exists
 * on the bundle (i.e. the target module is installed). The field keeps its
 * position because the field_group's `children` list — plain strings that carry
 * no config dependency — stays in the stored display; field_group simply skips
 * a listed child whose widget is absent, and renders it in place once this
 * helper attaches it.
 *
 * The parent module owns this mechanism; each content sub-module owns its own
 * field→widget data and calls this helper from its own hook, so the parent
 * never hardcodes sub-module bundle or field names.
 */
final class CrossReferenceFieldWidgets {

  /**
   * Attaches each widget whose field instance exists on the bundle.
   *
   * @param \Drupal\Core\Entity\Display\EntityFormDisplayInterface $display
   *   The form display being altered.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $fieldManager
   *   Used to detect which reference fields exist on the bundle.
   * @param string $entityTypeId
   *   The display's target entity type (typically 'node').
   * @param string $bundle
   *   The display's target bundle.
   * @param array<string, array<string, mixed>> $widgets
   *   Map of field machine name to its form-display component definition — the
   *   same array shape a stored `content.<field>` entry holds: keys `type`,
   *   `weight`, `region`, `settings`, `third_party_settings`.
   */
  public static function attachAvailable(
    EntityFormDisplayInterface $display,
    EntityFieldManagerInterface $fieldManager,
    string $entityTypeId,
    string $bundle,
    array $widgets,
  ): void {
    $definitions = $fieldManager->getFieldDefinitions($entityTypeId, $bundle);
    // Keys are field machine names — always strings — so no scalar-key gate is
    // needed here.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($widgets as $fieldName => $component) {
      if (isset($definitions[$fieldName])) {
        $display->setComponent($fieldName, $component);
      }
    }
  }

}
