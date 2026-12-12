<?php

/**
 * @file
 * Post-update functions for apex_builder_announcement.
 */

declare(strict_types=1);

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;

/**
 * Adds the shared Sections field and its display rows to Announcement.
 */
function apex_builder_announcement_post_update_add_sections(): void {
  // New sites get the field from config/optional. This path is for sites that
  // installed Announcement before it carried Sections. Every shipped value is
  // read
  // from this module's own config/optional files, so there is no second copy
  // of the field or its display settings. Nothing is deleted or overwritten,
  // no content changes, and a second run finds every piece present.
  $bundle = 'apex_announcement';
  $field = 'apex_sections';
  $source = new FileStorage(\Drupal::service('extension.list.module')->getPath('apex_builder_announcement') . '/config/optional');

  // The shared storage comes from apex_builder and needs paragraphs. Without
  // it, or without the node type, there is nothing to attach to.
  if (FieldStorageConfig::loadByName('node', $field) === NULL || NodeType::load($bundle) === NULL) {
    return;
  }

  // Creating the field makes core hide it on every display, so a hidden row
  // is the site's own choice only when the field already existed.
  $created = FieldConfig::loadByName('node', $bundle, $field) === NULL;
  if ($created) {
    $definition = $source->read('field.field.node.' . $bundle . '.' . $field);
    if (is_array($definition)) {
      FieldConfig::create($definition)->save();
    }
  }

  // Form display: place the widget only when the site has not placed it, and
  // list it in the same field group the shipped display uses.
  $form_display = EntityFormDisplay::load('node.' . $bundle . '.default');
  $shipped_form = $source->read('core.entity_form_display.node.' . $bundle . '.default');
  if ($form_display !== NULL && is_array($shipped_form) && isset($shipped_form['content'][$field]) && $form_display->getComponent($field) === NULL) {
    $form_display->setComponent($field, $shipped_form['content'][$field]);
    foreach ($shipped_form['third_party_settings']['field_group'] ?? [] as $group_name => $group) {
      if (!is_string($group_name) || !is_array($group) || !in_array($field, $group['children'] ?? [], TRUE)) {
        continue;
      }
      $site_group = $form_display->getThirdPartySetting('field_group', $group_name);
      if (is_array($site_group) && !in_array($field, $site_group['children'] ?? [], TRUE)) {
        $site_group['children'][] = $field;
        $form_display->setThirdPartySetting('field_group', $group_name, $site_group);
      }
    }
    $form_display->save();
  }

  // View displays: show it on the default display, hide it on every other one
  // the site has (card, row, compact and any added since). A display where the
  // site already placed or hid it is left as it is.
  $shipped_view = $source->read('core.entity_view_display.node.' . $bundle . '.default');
  /** @var \Drupal\Core\Entity\EntityInterface[] $displays */
  $displays = \Drupal::entityTypeManager()->getStorage('entity_view_display')->loadByProperties([
    'targetEntityType' => 'node',
    'bundle' => $bundle,
  ]);
  foreach ($displays as $display) {
    if (!$display instanceof EntityViewDisplay || $display->getComponent($field) !== NULL || (!$created && isset($display->get('hidden')[$field]))) {
      continue;
    }
    if ($display->getMode() === 'default' && is_array($shipped_view) && isset($shipped_view['content'][$field])) {
      $display->setComponent($field, $shipped_view['content'][$field]);
    }
    else {
      $display->removeComponent($field);
    }
    $display->save();
  }
}
