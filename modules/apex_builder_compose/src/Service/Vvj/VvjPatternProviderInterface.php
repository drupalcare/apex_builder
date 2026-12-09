<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\VvjPattern;

/**
 * Provides the VVJ patterns Compose knows about and which are installed.
 *
 * Compose depends on no VVJ module; this reads the curated registry and checks
 * the Views style plugin manager (when Views is present) to report which
 * patterns can actually be built right now.
 */
interface VvjPatternProviderInterface {

  /**
   * All known patterns, keyed by pattern id, installed or not.
   *
   * @return array<string, \Drupal\apex_builder_compose\Model\VvjPattern>
   *   Every curated pattern.
   */
  public function all(): array;

  /**
   * Only the patterns whose Views style plugin is installed.
   *
   * @return array<string, \Drupal\apex_builder_compose\Model\VvjPattern>
   *   The buildable patterns, keyed by pattern id.
   */
  public function installed(): array;

  /**
   * Gets one pattern by id.
   *
   * @param string $id
   *   The pattern (module) machine name.
   *
   * @return \Drupal\apex_builder_compose\Model\VvjPattern|null
   *   The pattern, or NULL when it is not in the registry.
   */
  public function get(string $id): ?VvjPattern;

}
