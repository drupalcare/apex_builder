<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Preview;

use Drupal\apex_builder_compose\Model\PageSpec;

/**
 * Renders a validated page spec as a read-only review preview.
 *
 * The preview is the pre-commit review surface: the editor sees the proposed
 * sections, their drafted copy, and their nesting before anything is written to
 * the node. All AI text is rendered escaped; structural editing (reorder,
 * remove) happens client-side against the paired hidden spec field.
 */
interface PageSpecPreviewBuilderInterface {

  /**
   * Builds the preview render array for a page spec.
   *
   * @param \Drupal\apex_builder_compose\Model\PageSpec $spec
   *   The validated page spec.
   *
   * @return array<string, mixed>
   *   A render array; an empty-state message when the spec has no sections.
   */
  public function build(PageSpec $spec): array;

}
