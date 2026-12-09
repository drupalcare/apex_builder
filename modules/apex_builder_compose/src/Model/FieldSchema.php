<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

use Drupal\apex_builder_compose\FieldRole;

/**
 * One field of a paragraph bundle, described for AI composition.
 */
final class FieldSchema {

  /**
   * Constructs a FieldSchema.
   *
   * @param string $name
   *   The field machine name.
   * @param string $label
   *   The human field label.
   * @param \Drupal\apex_builder_compose\FieldRole $role
   *   The field's composition role.
   * @param list<string> $childBundles
   *   For a Children field, the paragraph bundles it may contain; empty means
   *   any bundle is allowed.
   */
  public function __construct(
    public readonly string $name,
    public readonly string $label,
    public readonly FieldRole $role,
    public readonly array $childBundles = [],
  ) {}

}
