<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Traits;

use Drupal\Core\Extension\ExtensionDiscovery;

/**
 * Skips a test when the optional AI contrib it needs is not installed.
 *
 * `ai_agents` and `ai_assistant_api` are not dependencies (the info.yml
 * requires only `apex_builder:apex_builder_ai` and `ai:ai`), so a test needing
 * one tests an optional surface and should not run, rather than error, when it
 * is absent.
 *
 * A second copy of the trait in apex_ai_bridge: `apex_builder` is a separate
 * drupal.org project and its tests cannot reach another project's test
 * namespace.
 *
 * The check runs before the container exists (KernelTestBase resolves $modules
 * during parent::setUp()), so it uses core's `ExtensionDiscovery`, which needs
 * only DRUPAL_ROOT. Counting directory levels by hand (`dirname(__DIR__, 7)`)
 * was wrong on a real `web/modules/contrib/` install, where every module
 * looked absent and the class skipped green. A wrong answer here is a skip,
 * and a skip is green.
 *
 * @package Drupal\Tests\apex_builder_ai_bridge\Traits
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait OptionalAiContribTrait {

  /**
   * Skips the test unless every named module is discoverable on disk.
   *
   * @param list<string> $modules
   *   Module machine names.
   */
  protected function skipWithoutOptionalContrib(array $modules): void {
    $missing = [];
    $available = self::discoverModules();

    foreach ($modules as $module) {
      if (!array_key_exists($module, $available)) {
        $missing[] = $module;
      }
    }

    if ($missing !== []) {
      $this->markTestSkipped(sprintf(
        'Optional AI contrib not installed: %s. These modules are not '
        . 'dependencies of apex_builder_ai_bridge, so the surfaces they '
        . 'provide cannot be exercised here. Install them to run this class.',
        implode(', ', $missing),
      ));
    }
  }

  /**
   * Every module Drupal can see on disk, keyed by machine name.
   *
   * @return array<string, \Drupal\Core\Extension\Extension>
   *   The discovered modules. Empty when there is no Drupal root to scan, so
   *   every named module reads as missing and the test skips.
   */
  private static function discoverModules(): array {
    if (!defined('DRUPAL_ROOT') || !is_dir(DRUPAL_ROOT . '/core')) {
      return [];
    }

    $discovery = new ExtensionDiscovery(DRUPAL_ROOT, FALSE);

    return $discovery->scan('module');
  }

}
