<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Helper;

/**
 * Removes references to a bundle from cross-bundle entity_reference fields.
 *
 * Drupal's config dependency cascade calls
 * \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem::onDependencyRemoval()
 * when a target bundle is removed. That handler unsets the bundle from
 * `handler_settings.target_bundles`, and if the array is now empty it logs an
 * error and returns TRUE — meaning Drupal keeps the field with a broken
 * (empty) target_bundles instead of cascade-deleting it. For partial
 * uninstalls (e.g., uninstall apex_builder_person while apex_builder_event
 * stays) this leaves orphaned half-broken fields. For batch uninstalls it
 * floods the log with errors even though the fields ultimately go away with
 * their owning bundle.
 *
 * Each content sub-module's hook_uninstall calls this helper with its own
 * bundle name. The helper runs BEFORE Drupal's config.manager removes the
 * bundle, deleting any field that references it (and only it). By the time
 * Drupal's cascade fires, no field references the bundle being removed —
 * no warnings, no orphans.
 */
final class BundleReferenceCleanup {

  /**
   * Removes references to a bundle from entity_reference field configs.
   *
   * @param string $entityTypeId
   *   The target entity type owning the bundle (typically 'node').
   * @param string $bundle
   *   The bundle being uninstalled.
   */
  public static function removeReferencesTo(string $entityTypeId, string $bundle): void {
    /** @var \Drupal\field\Entity\FieldConfig[] $fields */
    $fields = \Drupal::entityTypeManager()
      ->getStorage('field_config')
      ->loadByProperties(['field_type' => 'entity_reference']);

    foreach ($fields as $field) {
      if ($field->getFieldStorageDefinition()->getSetting('target_type') !== $entityTypeId) {
        continue;
      }
      $handlerSettings = $field->getSetting('handler_settings') ?? [];
      if (empty($handlerSettings['target_bundles'][$bundle])) {
        continue;
      }

      unset($handlerSettings['target_bundles'][$bundle]);
      if (empty($handlerSettings['target_bundles'])) {
        $field->delete();
      }
      else {
        $field->setSetting('handler_settings', $handlerSettings);
        $field->save();
      }
    }
  }

}
