<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_compose\Model\PageSpec;

/**
 * The single entry point from a brief to a validated, buildable page spec.
 *
 * Chains generation and validation so callers (the Compose panel, Drush, tests)
 * get a safe PageSpec back and never touch raw AI output. The compose engine
 * then builds the returned spec onto a node.
 */
interface ComposePlannerInterface {

  /**
   * Whether Compose can run (an AI provider is configured).
   *
   * @return bool
   *   TRUE when plan() would reach a provider.
   */
  public function isAvailable(): bool;

  /**
   * Plans a page from a brief: generate, then validate.
   *
   * @param string $brief
   *   The user's description of the page they want.
   *
   * @return \Drupal\apex_builder_compose\Model\PageSpec
   *   The validated page spec; empty when nothing valid was produced.
   *
   * @throws \RuntimeException
   *   When no provider is available or the model returns no valid JSON.
   */
  public function plan(string $brief): PageSpec;

}
