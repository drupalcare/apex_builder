<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Registry;

use Drupal\apex_builder_compose\FieldRole;

/**
 * Classifies a paragraph field into a composition role.
 */
interface FieldClassifierInterface {

  /**
   * Determines the composition role of a field.
   *
   * @param string $fieldType
   *   The field type plugin id (e.g. 'text_long', 'entity_reference').
   * @param string|null $targetType
   *   For reference fields, the target entity type id (e.g. 'media',
   *   'paragraph'); NULL otherwise.
   *
   * @return \Drupal\apex_builder_compose\FieldRole
   *   The field's composition role.
   */
  public function classify(string $fieldType, ?string $targetType = NULL): FieldRole;

  /**
   * Whether a role's value is something the AI writes.
   *
   * @param \Drupal\apex_builder_compose\FieldRole $role
   *   The field role.
   *
   * @return bool
   *   TRUE when the AI fills the field (Text or Link).
   */
  public function isAiFillable(FieldRole $role): bool;

}
