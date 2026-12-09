<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

/**
 * One validated section of a page: a bundle, its field values, its children.
 *
 * Produced only by the validator, so a SectionSpec is always safe to build:
 * the bundle exists and is exposed, every field is fillable, every child is an
 * allowed bundle in a real container field, and any view spec is buildable.
 */
final class SectionSpec {

  /**
   * Constructs a SectionSpec.
   *
   * @param string $bundle
   *   The paragraph bundle machine name.
   * @param array<string, string> $fields
   *   Fillable field machine name => sanitized value.
   * @param array<string, list<\Drupal\apex_builder_compose\Model\SectionSpec>> $children
   *   Container field machine name => ordered child sections.
   * @param \Drupal\apex_builder_compose\Model\ViewSpec|null $view
   *   For a views section, the validated dynamic View to build and embed.
   */
  public function __construct(
    public readonly string $bundle,
    public readonly array $fields = [],
    public readonly array $children = [],
    public readonly ?ViewSpec $view = NULL,
  ) {}

}
