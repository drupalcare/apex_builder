<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\ViewSpec;

/**
 * Validates a raw AI "view" descriptor into a safe, buildable ViewSpec.
 *
 * The trust boundary for dynamic sections: the pattern must be installed, the
 * source must be a real content type, and the count is clamped. Anything else
 * is rejected (NULL), so the caller drops the dynamic section.
 */
interface ViewSpecValidatorInterface {

  /**
   * Validates a raw view descriptor.
   *
   * @param mixed $raw
   *   The raw descriptor (expected: {pattern, source, count}).
   *
   * @return \Drupal\apex_builder_compose\Model\ViewSpec|null
   *   The validated spec, or NULL when it cannot be built.
   */
  public function validate(mixed $raw): ?ViewSpec;

}
