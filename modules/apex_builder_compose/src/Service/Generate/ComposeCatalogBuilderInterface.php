<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

/**
 * Renders the exposed bundle schemas as a compact catalog for the AI prompt.
 *
 * This is the single thing that teaches the model what it is allowed to build:
 * the bundle ids, the fields it may write, and the container fields it may nest
 * into. It is derived from the live registry, so the catalog can never drift
 * from what the validator will accept.
 */
interface ComposeCatalogBuilderInterface {

  /**
   * Builds the section-type catalog text for the system prompt.
   *
   * @return string
   *   A human-readable, token-frugal description of every composable bundle,
   *   or a short "nothing available" line when the site has no exposed bundle.
   */
  public function build(): string;

}
