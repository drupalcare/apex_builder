<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every optional config the suite ships can actually be installed by it.
 *
 * Core installs optional config only when every dependency it names is
 * already present, and says nothing when one is missing. Each listing names
 * three view modes, so one absent view mode silently takes all twelve
 * listings down.
 *
 * This pins the half a static check can decide: every config dependency of
 * every optional config the suite ships is itself shipped by the suite (or by
 * a module the suite depends on).
 *
 * It does not pin that config reaches a site where the module was already
 * installed: `config/optional` is read at install time only, and the suite
 * ships no post-update.
 *
 * The minimum counts are the control: "every dependency is shipped" is
 * satisfied by a scan that finds no optional config at all.
 */
#[Group('apex_builder')]
final class OptionalConfigClosureDriftTest extends TestCase {

  /**
   * Named allowance: config shipped by a module this suite depends on.
   *
   * Maps config name => reason.
   *
   * `apex_builder.info.yml` depends on `apex:apex_responsive_image` (Lead
   * decision A3), which ships these modes in its own config/optional and
   * is installed first. The displays name them in `dependencies.config`, so
   * they resolve on any site that installs this suite. The test cannot read
   * a sibling module's config in a source-only checkout, so each name is
   * allowed explicitly; anything else still fails.
   */
  private const EXTERNAL_CONFIG_WITH_REASON = [
    'apex_responsive_image.responsive_image_mode.apex_card' => 'apex_responsive_image, declared dependency',
    'apex_responsive_image.responsive_image_mode.apex_hero' => 'apex_responsive_image, declared dependency',
    'apex_responsive_image.responsive_image_mode.apex_content' => 'apex_responsive_image, declared dependency',
  ];

  /**
   * Every config dependency of shipped optional config is shipped too.
   */
  public function testEveryOptionalConfigDependencyIsShippedBySuite(): void {
    $optional = $this->optionalConfig();
    $shipped = $this->shippedConfigNames();

    $this->assertGreaterThanOrEqual(12, count($optional), sprintf(
      'Found %d optional config files, expected at least 12 (the listings '
      . 'alone are twelve). A smaller number means this scan stopped finding '
      . 'them, not that the suite stopped shipping them — and the assertion '
      . 'below would then pass on an empty set.',
      count($optional),
    ));

    $unshippable = [];
    $checked = 0;

    foreach ($optional as $file => $data) {
      if (!is_string($file)) {
        continue;
      }
      foreach ($data['dependencies']['config'] ?? [] as $dependency) {
        $checked++;
        if (!isset($shipped[$dependency])
          && !isset(self::EXTERNAL_CONFIG_WITH_REASON[$dependency])) {
          $unshippable[] = sprintf('%s needs %s', basename($file), $dependency);
        }
      }
    }

    $this->assertGreaterThanOrEqual(15, $checked, sprintf(
      'Parsed %d config dependencies, expected at least 15. Fewer means the '
      . 'dependency blocks stopped being read, not that they stopped '
      . 'existing.',
      $checked,
    ));

    $this->assertSame([], $unshippable, sprintf(
      "%d optional config file(s) depend on config this suite does not "
      . "ship:\n  %s\n\nCore installs optional config only when EVERY "
      . "dependency is already present, and it reports nothing when one is "
      . "missing. On 2026-08-25 a single absent view mode kept all twelve "
      . "listings off a live site with no error anywhere. Ship the "
      . "dependency, or drop it from the config that names it.",
      count($unshippable),
      implode("\n  ", $unshippable),
    ));
  }

  /**
   * The three view modes the listings share are shipped by the PARENT.
   *
   * Separate because the closure test is satisfied by any module shipping
   * them: a shared dependency shipped from twelve sub-modules would collide on
   * the second install, as field storage would.
   */
  public function testTheSharedViewModesAreShippedByTheParent(): void {
    $root = dirname(__DIR__, 3);

    foreach (['card', 'compact', 'row'] as $mode) {
      $path = $root . '/config/optional/core.entity_view_mode.node.'
        . $mode . '.yml';
      $this->assertFileExists($path, sprintf(
        'The `%s` view mode is not shipped by the parent. Every listing names '
        . 'all three as a dependency, so a missing one stops all of them '
        . 'installing — and nothing anywhere reports it.',
        $mode,
      ));
    }
  }

  /**
   * Every optional config file the suite ships, keyed by path.
   *
   * @return array<string, array<string, mixed>>
   *   Absolute path => parsed YAML.
   */
  private function optionalConfig(): array {
    $root = dirname(__DIR__, 3);
    $found = array_merge(
      glob($root . '/config/optional/*.yml') ?: [],
      glob($root . '/modules/*/config/optional/*.yml') ?: [],
    );
    $parsed = [];

    foreach ($found as $file) {
      $data = Yaml::parseFile($file);
      if (is_array($data)) {
        $parsed[$file] = $data;
      }
    }

    return $parsed;
  }

  /**
   * Every config name that is installable when this suite is installed.
   *
   * The suite's own config plus the config shipped by every module the suite
   * declares a dependency on (for example core's `image.style.medium`).
   *
   * @return array<string, true>
   *   Config name => TRUE, so lookups are a hash hit rather than a scan.
   */
  private function shippedConfigNames(): array {
    $root = dirname(__DIR__, 3);
    $dirs = [
      $root . '/config/install',
      $root . '/config/optional',
    ];
    foreach (glob($root . '/modules/*', GLOB_ONLYDIR) ?: [] as $module) {
      $dirs[] = $module . '/config/install';
      $dirs[] = $module . '/config/optional';
    }

    // Everything the declared dependencies bring with them: Drupal installs
    // them first. Core is located rather than assumed at a fixed depth, since
    // the module sits at `web/modules/custom/apex_builder` on drupal.org CI
    // and there is no core at all in a source-only repository.
    $core = $this->locateCoreModules();
    if ($core === NULL) {
      $this->markTestSkipped(
        'Cannot locate a Drupal core/modules directory from '
        . __DIR__ . ' or DRUPAL_ROOT. This test resolves a core-provided '
        . 'dependency\'s config from there, so without it every such '
        . 'dependency would look unshipped and the assertion would fail on '
        . 'correct config. Skipped rather than failed, because an absent core '
        . 'is a property of the CHECKOUT, not of the code under test.',
      );
    }
    foreach ($this->declaredModuleDependencies() as $module) {
      $dirs[] = $core . '/' . $module . '/config/install';
      $dirs[] = $core . '/' . $module . '/config/optional';
    }

    $names = [];
    foreach ($dirs as $dir) {
      foreach (glob($dir . '/*.yml') ?: [] as $file) {
        $names[basename($file, '.yml')] = TRUE;
      }
    }

    return $names;
  }

  /**
   * The path to core's `modules` directory, or NULL if there is no core here.
   *
   * Tries, in order: the `DRUPAL_ROOT` constant the test runner defines when it
   * bootstraps from a real site; then each ancestor of this file, which covers
   * both the monorepo layout and drupal.org's `web/modules/custom/<name>`.
   *
   * @return string|null
   *   An existing directory, or NULL.
   */
  private function locateCoreModules(): ?string {
    if (defined('DRUPAL_ROOT') && is_dir(DRUPAL_ROOT . '/core/modules')) {
      return DRUPAL_ROOT . '/core/modules';
    }

    $dir = __DIR__;
    while ($dir !== '/' && $dir !== '') {
      if (is_dir($dir . '/core/modules')) {
        return $dir . '/core/modules';
      }
      $dir = dirname($dir);
    }

    return NULL;
  }

  /**
   * Every module this suite declares a dependency on, without its namespace.
   *
   * @return list<string>
   *   Machine names, e.g. `image`, `node`, `taxonomy`.
   */
  private function declaredModuleDependencies(): array {
    $root = dirname(__DIR__, 3);
    $manifests = array_merge(
      glob($root . '/*.info.yml') ?: [],
      glob($root . '/modules/*/*.info.yml') ?: [],
    );
    $modules = [];

    foreach ($manifests as $manifest) {
      $data = Yaml::parseFile($manifest);
      foreach ((is_array($data) ? $data['dependencies'] ?? [] : []) as $dep) {
        if (!is_string($dep)) {
          continue;
        }
        $name = str_contains($dep, ':') ? explode(':', $dep, 2)[1] : $dep;
        $modules[trim($name)] = TRUE;
      }
    }

    return array_keys($modules);
  }

}
