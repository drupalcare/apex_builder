<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\ViewSpec;

/**
 * Builds a Views block that renders a content type with a VVJ pattern.
 *
 * Given a validated ViewSpec it creates (or replaces) a View with a block
 * display, the pattern's Views style, a fields row, and a content-type filter,
 * then returns the reference a views_bundle paragraph embeds.
 */
interface ViewBlockFactoryInterface {

  /**
   * Creates the View block for a spec.
   *
   * @param \Drupal\apex_builder_compose\Model\ViewSpec $spec
   *   The validated view spec.
   *
   * @return array{view_id: string, display_id: string}|null
   *   The view + display reference, or NULL when the View could not be built.
   */
  public function create(ViewSpec $spec): ?array;

}
