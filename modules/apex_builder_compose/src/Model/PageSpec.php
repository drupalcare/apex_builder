<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

/**
 * A validated page: an ordered list of sections ready for the compose engine.
 */
final class PageSpec {

  /**
   * Constructs a PageSpec.
   *
   * @param list<\Drupal\apex_builder_compose\Model\SectionSpec> $sections
   *   The ordered top-level sections.
   */
  public function __construct(
    public readonly array $sections = [],
  ) {}

}
