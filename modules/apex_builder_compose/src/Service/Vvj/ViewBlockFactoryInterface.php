<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\ViewSpec;

/**
 * Builds a Views block that renders a content type with a VVJ pattern.
 *
 * Given a validated ViewSpec it creates a View with a block display, the
 * pattern's Views style, a fields row, and a content-type filter, then returns
 * the reference a views_bundle paragraph embeds. Specs with the same content
 * type, pattern and count share one View, which is never changed once it
 * exists.
 */
interface ViewBlockFactoryInterface {

  /**
   * Creates the View block for a spec, or reuses the existing one.
   *
   * @param \Drupal\apex_builder_compose\Model\ViewSpec $spec
   *   The validated view spec.
   *
   * @return array{view_id: string, display_id: string}|null
   *   The view + display reference, or NULL when the View could not be built
   *   or the existing one is disabled or no longer has its block display.
   */
  public function create(ViewSpec $spec): ?array;

}
