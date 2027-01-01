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

  /**
   * Builds the deterministic, reusable id of the View for this spec.
   *
   * The full content type name is kept, because the View shows only that type:
   * "event" and "apex_event" must not meet on one id. Views made up to 1.0.1
   * are named apex_cmp_* without the leading "apex_" of the type. The prefix
   * differs so that such a View is never reused for the wrong type; pages that
   * show one keep it.
   *
   * @return string
   *   The View config id.
   */
  public function viewId(): string {
    $source = preg_replace('/[^a-z0-9_]/', '', strtolower($this->sourceBundle)) ?? 'node';

    return sprintf('apex_compose_%s_%s_%d', $source, $this->pattern->id, $this->count);
  }

}
