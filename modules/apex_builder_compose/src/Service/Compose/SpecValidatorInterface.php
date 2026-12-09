<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Compose;

use Drupal\apex_builder_compose\Model\PageSpec;

/**
 * Turns raw AI page JSON into a safe, buildable page spec.
 *
 * This is the trust boundary: nothing the AI returns reaches the compose
 * engine unchecked. Unknown or hidden bundles, unknown or non-fillable fields,
 * invalid nesting, over-long values, and runaway counts are all dropped.
 */
interface SpecValidatorInterface {

  /**
   * Validates raw decoded AI JSON against the bundle registry.
   *
   * @param array<string, mixed> $raw
   *   The decoded AI response (expects a 'sections' list).
   *
   * @return \Drupal\apex_builder_compose\Model\PageSpec
   *   The validated page spec; empty when nothing valid was found.
   */
  public function validate(array $raw): PageSpec;

}
