<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

use Drupal\apex_builder_compose\Placement;

/**
 * A paragraph bundle described for the AI: what it is and what it holds.
 */
final class BundleSchema {

  /**
   * Constructs a BundleSchema.
   *
   * @param string $bundle
   *   The paragraph bundle machine name.
   * @param string $label
   *   The human bundle label.
   * @param string $description
   *   A one-line description (from guidance, or the label as fallback).
   * @param string $category
   *   A grouping label such as 'content', 'layout', or 'media'.
   * @param list<\Drupal\apex_builder_compose\Model\FieldSchema> $fields
   *   The composable fields (Text / Link / Image / Children).
   * @param \Drupal\apex_builder_compose\Placement $placement
   *   Where the bundle may appear (top-level, or child-only).
   */
  public function __construct(
    public readonly string $bundle,
    public readonly string $label,
    public readonly string $description,
    public readonly string $category,
    public readonly array $fields,
    public readonly Placement $placement = Placement::Top,
  ) {}

}
