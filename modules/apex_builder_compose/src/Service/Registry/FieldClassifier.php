<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Registry;

use Drupal\apex_builder_compose\FieldRole;

/**
 * Classifies paragraph fields by type and target — no config duplication.
 */
final class FieldClassifier implements FieldClassifierInterface {

  /**
   * {@inheritdoc}
   */
  public function classify(string $fieldType, ?string $targetType = NULL): FieldRole {
    return match ($fieldType) {
      'text_long', 'text_with_summary', 'text', 'string', 'string_long' => FieldRole::Text,
      'link' => FieldRole::Link,
      'list_string', 'list_integer', 'list_float' => FieldRole::Choice,
      'boolean' => FieldRole::Structural,
      'entity_reference_revisions' => FieldRole::Children,
      'entity_reference' => match ($targetType) {
        'media' => FieldRole::Image,
        'paragraph' => FieldRole::Children,
        default => FieldRole::Reference,
      },
      default => FieldRole::Structural,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function isAiFillable(FieldRole $role): bool {
    return $role === FieldRole::Text || $role === FieldRole::Link;
  }

}
