<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A display never carries a cross-module dependency for a field it hides.
 *
 * A field like `field.field.node.apex_article.apex_author` is an entity
 * reference whose `target_bundles` names `apex_person`, so its dependencies
 * include `node.type.apex_person`. Until `apex_builder_person` is installed the
 * instance is unmet, and `ConfigInstaller::installOptionalConfig()` silently
 * skips every view display that lists it.
 *
 * The invariant is absolute: if the field is not in `content:`, neither the
 * `hidden:` entry nor the dependency belongs there. Carrying a dependency for
 * a field the display does not render costs the whole display, and removing
 * both is a no-op for rendering.
 *
 * Not pinned: a display that genuinely places a cross-module field still
 * cannot install without that module (the `.default` displays plus
 * `apex_event.row`). What such a bundle should look like without its target
 * content type is a product decision.
 */
#[Group('apex_builder')]
final class HiddenFieldCrossModuleDependencyTest extends TestCase {

  /**
   * The sub-module directory.
   */
  private const MODULES = __DIR__ . '/../../../modules';

  /**
   * A bundle whose owner is known, proving the owner map resolved correctly.
   */
  private const KNOWN_BUNDLE = 'apex_person';

  /**
   * The module that must own self::KNOWN_BUNDLE.
   */
  private const KNOWN_OWNER = 'apex_builder_person';

  /**
   * No display depends on a cross-module field it does not render.
   */
  public function testNoHiddenFieldCarriesCrossModuleDependency(): void {
    $owner = $this->bundleOwners();
    $offenders = [];

    foreach ($this->displays() as $file) {
      $module = $this->moduleOf($file);
      $display = Yaml::parseFile($file);

      foreach (($display['dependencies']['config'] ?? []) as $dependency) {
        if (!str_starts_with($dependency, 'field.field.')) {
          continue;
        }
        $fieldFile = dirname($file) . '/' . $dependency . '.yml';
        if (!is_file($fieldFile)) {
          continue;
        }
        $fieldName = explode('.', $dependency, 5)[4] ?? '';
        // A field the display actually renders is out of scope: see the
        // docblock. Only a HIDDEN field is an unambiguous defect.
        if (isset($display['content'][$fieldName])) {
          continue;
        }

        foreach ((Yaml::parseFile($fieldFile)['dependencies']['config'] ?? []) as $config) {
          if (!str_starts_with($config, 'node.type.')) {
            continue;
          }
          $bundle = substr($config, strlen('node.type.'));
          if (($owner[$bundle] ?? $module) === $module) {
            continue;
          }
          $offenders[] = sprintf(
            '%s hides %s but depends on it, and that field needs %s from %s',
            basename($file, '.yml'),
            $fieldName,
            $config,
            $owner[$bundle],
          );
        }
      }
    }

    sort($offenders);
    self::assertSame([], $offenders, sprintf(
      "%d display(s) carry a dependency on a cross-module field they do not "
      . "render. Core skips the ENTIRE display when that dependency is unmet, "
      . "so a hidden field costs the whole display on any site that does not "
      . "install the other module -- silently. Remove the field from both "
      . "`hidden:` and `dependencies.config`; rendering does not change.\n  %s",
      count($offenders),
      implode("\n  ", $offenders),
    ));
  }

  /**
   * The scan reaches the displays and resolves owners correctly.
   *
   * Without this, a wrong path or a mis-parsed owner map makes every
   * comparison above match and the test passes having measured nothing.
   */
  public function testTheScanResolvesOwnersAndFindsDisplays(): void {
    $owner = $this->bundleOwners();

    self::assertSame(self::KNOWN_OWNER, $owner[self::KNOWN_BUNDLE] ?? NULL, sprintf(
      'Bundle %s resolved to owner "%s", expected "%s". The owner map is '
      . 'wrong, so every cross-module comparison in this file is void.',
      self::KNOWN_BUNDLE,
      $owner[self::KNOWN_BUNDLE] ?? 'nothing',
      self::KNOWN_OWNER,
    ));

    self::assertGreaterThanOrEqual(40, count($this->displays()), sprintf(
      'Found only %d shipped view display(s). The suite ships far more, so '
      . 'the scan is not reaching them.',
      count($this->displays()),
    ));
  }

  /**
   * Every shipped view display in the sub-modules.
   *
   * @return array<int, string>
   *   Absolute paths, sorted.
   */
  private function displays(): array {
    $files = glob(
      self::MODULES . '/*/config/optional/core.entity_view_display.*.yml'
    ) ?: [];
    sort($files);

    return $files;
  }

  /**
   * Which sub-module ships which node type.
   *
   * @return array<string, string>
   *   Bundle machine name => owning module.
   */
  private function bundleOwners(): array {
    $owners = [];
    foreach (glob(self::MODULES . '/*/config/optional/node.type.*.yml') ?: [] as $file) {
      $bundle = substr(basename($file), strlen('node.type.'), -4);
      $owners[$bundle] = $this->moduleOf($file);
    }

    return $owners;
  }

  /**
   * The sub-module a shipped config file belongs to.
   *
   * @param string $file
   *   Absolute path to a file under a sub-module's config directory.
   *
   * @return string
   *   The sub-module's machine name.
   */
  private function moduleOf(string $file): string {
    return basename(dirname($file, 3));
  }

}
