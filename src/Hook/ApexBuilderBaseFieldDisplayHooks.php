<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Makes the node title, author and date manageable in Manage display.
 *
 * Core declares the node title with `form` display configurable and `view`
 * not (`node/src/Entity/Node.php`, baseFieldDefinitions()), so in every view
 * mode it renders at a hard-coded weight of -5 with no formatter choice. This
 * hook replaces the field layer Display Suite would have provided.
 *
 * `created` and `uid` too: a base field that is neither configurable nor named
 * in a display's `hidden` list is added by core as visible.
 *
 * The theme must not print the label for a view mode where the title is an
 * enabled component, or the card shows its title twice (`apex_theme`'s
 * `node--card.html.twig` and siblings).
 */
final class ApexBuilderBaseFieldDisplayHooks {

  /**
   * Base fields that become manageable rows in Manage display.
   *
   * A named list rather than "everything": once configurable, a display that
   * does not name the field decides its fate, not core's default.
   */
  private const CONFIGURABLE = ['title', 'created', 'uid'];

  /**
   * Marks those base fields display-configurable for the view.
   *
   * Node only: `hook_entity_base_field_info_alter()` runs for every entity
   * type, and other UIs are not this module's.
   *
   * @param array<string, \Drupal\Core\Field\FieldDefinitionInterface> $fields
   *   The base field definitions, by field name.
   * @param \Drupal\Core\Entity\EntityTypeInterface $entityType
   *   The entity type they belong to.
   */
  #[Hook('entity_base_field_info_alter')]
  public function baseFieldInfoAlter(array &$fields, $entityType): void {
    if ($entityType->id() !== 'node') {
      return;
    }

    foreach (self::CONFIGURABLE as $name) {
      $field = $fields[$name] ?? NULL;
      // Another module may already have removed or replaced the field.
      if ($field instanceof FieldDefinitionInterface
        && method_exists($field, 'setDisplayConfigurable')) {
        $field->setDisplayConfigurable('view', TRUE);
      }
    }
  }

}
