<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

/**
 * A validated request to build a dynamic View block for a page.
 *
 * Produced only by the ViewSpecValidator, so it is always safe to build: the
 * pattern is installed, the source is a real content type, and the count is
 * clamped.
 */
final class ViewSpec {

  /**
   * Constructs a ViewSpec.
   *
   * @param \Drupal\apex_builder_compose\Model\VvjPattern $pattern
   *   The installed VVJ pattern to render with.
   * @param string $sourceBundle
   *   The node bundle the View pulls its items from.
   * @param int $count
   *   The maximum number of items to show.
   */
  public function __construct(
    public readonly VvjPattern $pattern,
    public readonly string $sourceBundle,
    public readonly int $count,
  ) {}

}
