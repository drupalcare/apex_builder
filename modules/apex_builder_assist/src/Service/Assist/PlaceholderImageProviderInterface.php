<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

/**
 * Supplies a shared placeholder image file for empty content-type image fields.
 */
interface PlaceholderImageProviderInterface {

  /**
   * The placeholder file id, created once and reused.
   *
   * @return int|null
   *   The managed file id, or NULL when it cannot be created.
   */
  public function placeholder(): ?int;

}
