<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_compose\Model\PageSpec;

/**
 * Encodes a PageSpec back into the raw array shape the validator consumes.
 *
 * The inverse of SpecValidator: it lets a planned spec travel to the browser
 * (as the hidden field behind the preview) and come back to be re-validated on
 * Build. Because the round-trip shape is exactly the validator's input, the
 * validator stays the single trust boundary — client edits are re-checked, not
 * trusted.
 */
interface PageSpecEncoderInterface {

  /**
   * Encodes a page spec as a plain, JSON-serializable array.
   *
   * @param \Drupal\apex_builder_compose\Model\PageSpec $spec
   *   The page spec.
   *
   * @return array{sections: list<array<string, mixed>>}
   *   The raw array, shaped exactly like the validator's input.
   */
  public function encode(PageSpec $spec): array;

}
