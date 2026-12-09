<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins the two SEO fields every bundle carries, and where they may appear.
 *
 * THE RULE, one sentence: every content type this module ships gets
 * `apex_short_title` and `apex_meta_description`, editable on the form and
 * rendered nowhere in the page body.
 *
 * One test rather than two: they are the same fact (a bundle's short form for
 * a listing row and for a search result), authored together and invisible on
 * the page, and a bundle with only one is an oversight.
 *
 * `apex_short_title` is load-bearing: the `compact` view mode promotes it and
 * hides the node title, so a node with no short title would render a headless
 * row. `ApexBuilderListingHeadingHooks::entityViewAlter()` substitutes the
 * title at render time and reads `$display->getComponent('apex_short_title')`
 * for the weight, so the hook and the display are one mechanism in two files:
 * short title in `content`, node title in `hidden`, on every compact display.
 *
 * Storages are asserted at the parent and instances at the sub-modules: a
 * field storage is one config object shared by every bundle, so twelve
 * sub-modules each shipping one would collide on the second install.
 *
 * Every enumeration asserts a non-empty result first, since "every bundle has
 * the field" is satisfied by a scan that finds no bundles.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class SeoFieldRosterTest extends TestCase {

  /**
   * The two fields this test governs.
   */
  private const SEO_FIELDS = ['apex_short_title', 'apex_meta_description'];

  /**
   * Absolute path to the apex_builder module root.
   *
   * @var string
   */
  private string $moduleRoot;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // tests/src/Unit -> tests/src -> tests -> module root.
    $this->moduleRoot = dirname(__DIR__, 3);
  }

  /**
   * Every bundle this module ships carries both SEO fields.
   */
  public function testEveryBundleCarriesBothSeoFields(): void {
    $bundles = $this->bundles();

    $this->assertGreaterThanOrEqual(12, count($bundles), sprintf(
      'Found %d node.type files under %s/modules, expected at least 12. A '
      . 'smaller number means the glob has stopped matching, not that the '
      . 'module stopped shipping bundles -- and every assertion below would '
      . 'then pass on a short list.',
      count($bundles),
      $this->moduleRoot,
    ));

    $missing = [];
    foreach ($bundles as $bundle) {
      foreach (self::SEO_FIELDS as $field) {
        if (!$this->hasInstance($bundle, $field)) {
          $missing[] = $bundle . ' has no ' . $field;
        }
      }
    }

    $this->assertSame([], $missing, sprintf(
      "These bundles are missing an SEO field instance:\n  %s\n\n"
      . 'Add field.field.node.<bundle>.<field>.yml to the bundle module. '
      . 'Pre-release, sites install from scratch, so no post-update goes '
      . 'with it.',
      implode("\n  ", $missing),
    ));
  }

  /**
   * The parent ships the storage; no sub-module ships a second copy.
   *
   * Without the parent's file no instance installs; with a sub-module's own
   * copy the twelfth install collides with the first.
   */
  public function testTheParentOwnsBothStorages(): void {
    foreach (self::SEO_FIELDS as $field) {
      $path = $this->moduleRoot . '/config/optional/field.storage.node.'
        . $field . '.yml';
      $this->assertFileExists($path, sprintf(
        'The %s storage is not shipped by the parent. Every instance names it '
        . 'as a config dependency, and optional config installs only when '
        . 'EVERY dependency is already present -- so one absent storage takes '
        . 'all twelve instances down and nothing anywhere reports it.',
        $field,
      ));

      $duplicates = glob($this->moduleRoot
        . '/modules/*/config/optional/field.storage.node.' . $field . '.yml')
        ?: [];
      $this->assertSame([], $duplicates, sprintf(
        "%s storage is also shipped by a sub-module:\n  %s\n"
        . 'Field storage is one config object shared by every bundle, so a '
        . 'second copy is an install collision, not a duplicate file.',
        $field,
        implode("\n  ", array_map('basename', $duplicates)),
      ));
    }
  }

  /**
   * Both fields are editable on the form and hidden in the page body.
   *
   * Off the form display nobody can write the value; on the default view
   * display a search-engine description renders as visible body copy.
   */
  public function testBothAreEditableAndNeverRenderedInThePageBody(): void {
    $problems = [];
    $checked = 0;

    foreach ($this->bundles() as $bundle) {
      $form = $this->display('entity_form_display', $bundle, 'default');
      $view = $this->display('entity_view_display', $bundle, 'default');

      foreach (self::SEO_FIELDS as $field) {
        if (!$this->hasInstance($bundle, $field)) {
          // Reported by testEveryBundleCarriesBothSeoFields; not restated.
          continue;
        }
        $checked++;

        if (!isset($form['content'][$field])) {
          $problems[] = $bundle . ': ' . $field
            . ' has no widget on the default form display';
        }
        if (isset($view['content'][$field])) {
          $problems[] = $bundle . ': ' . $field
            . ' is rendered in the page body';
        }
      }
    }

    $this->assertGreaterThanOrEqual(24, $checked, sprintf(
      'Checked %d bundle/field pairs, expected at least 24 (12 bundles x 2 '
      . 'fields). Fewer means the displays stopped being read, not that they '
      . 'stopped existing.',
      $checked,
    ));

    $this->assertSame([], $problems, sprintf(
      "SEO fields are misplaced on these displays:\n  %s",
      implode("\n  ", $problems),
    ));
  }

  /**
   * Every compact display promotes the short title and hides the node title.
   *
   * The hook substitutes the node title only when the short title is empty. It
   * cannot defend against a display showing both (two headings) or one that
   * drops `apex_short_title` from `content` (`getComponent()` returns NULL and
   * the substitute stands at weight 0).
   *
   * Compact displays exist on the ten listable bundles only; `apex_page` and
   * `apex_landing_page` ship none, so this counts what it finds.
   */
  public function testEveryCompactRowHasExactlyOneHeading(): void {
    $paths = glob($this->moduleRoot
      . '/modules/*/config/optional/'
      . 'core.entity_view_display.node.*.compact.yml') ?: [];

    $this->assertGreaterThanOrEqual(10, count($paths), sprintf(
      'Found %d compact view displays, expected at least 10 (one per listable '
      . 'bundle). Fewer means this glob has stopped matching and the '
      . 'assertions below would pass on a short list.',
      count($paths),
    ));

    $problems = [];
    foreach ($paths as $path) {
      $bundle = $this->bundleFromDisplayPath($path);
      $display = Yaml::parseFile($path);

      if (!isset($display['content']['apex_short_title'])) {
        $problems[] = $bundle
          . ': apex_short_title is not a content component on compact, so the '
          . 'row it heads is described by no display';
      }
      if (isset($display['content']['title'])) {
        $problems[] = $bundle
          . ': the node title is ALSO shown on compact, so every row with a '
          . 'short title written renders two headings';
      }
    }

    $this->assertSame([], $problems, sprintf(
      "The compact heading contract is broken on these displays:\n  %s\n\n"
      . 'ApexBuilderListingHeadingHooks::entityViewAlter() substitutes the '
      . 'title only when the short title is EMPTY. It cannot repair a display '
      . 'that shows both, or one that never named the field.',
      implode("\n  ", $problems),
    ));
  }

  /**
   * Every bundle this module ships, read from its node.type file.
   *
   * @return list<string>
   *   The bundle machine names, sorted.
   */
  private function bundles(): array {
    $bundles = [];
    $pattern = $this->moduleRoot . '/modules/*/config/optional/node.type.*.yml';
    foreach (glob($pattern) ?: [] as $path) {
      $bundles[] = substr(basename($path, '.yml'), strlen('node.type.'));
    }
    sort($bundles);

    return $bundles;
  }

  /**
   * Whether a bundle ships an instance of one field.
   *
   * @param string $bundle
   *   The bundle machine name.
   * @param string $field
   *   The field machine name.
   *
   * @return bool
   *   TRUE when an instance file exists.
   */
  private function hasInstance(string $bundle, string $field): bool {
    $pattern = $this->moduleRoot . '/modules/*/config/optional/field.field.node.'
      . $bundle . '.' . $field . '.yml';

    return glob($pattern) !== [];
  }

  /**
   * One bundle's shipped display, decoded.
   *
   * @param string $kind
   *   Either `entity_form_display` or `entity_view_display`.
   * @param string $bundle
   *   The bundle machine name.
   * @param string $mode
   *   The display mode, e.g. `default` or `compact`.
   *
   * @return array<string, mixed>
   *   The decoded config, or an empty array when the module ships none.
   */
  private function display(string $kind, string $bundle, string $mode): array {
    $paths = glob($this->moduleRoot . '/modules/*/config/optional/core.'
      . $kind . '.node.' . $bundle . '.' . $mode . '.yml') ?: [];

    return $paths === [] ? [] : Yaml::parseFile($paths[0]);
  }

  /**
   * The bundle name inside a display config filename.
   *
   * `core.entity_view_display.node.<bundle>.<mode>.yml`, taken by position
   * from the end.
   *
   * @param string $path
   *   Absolute path to a display config file.
   *
   * @return string
   *   The bundle machine name.
   */
  private function bundleFromDisplayPath(string $path): string {
    $parts = explode('.', basename($path, '.yml'));

    return $parts[count($parts) - 2] ?? '';
  }

}
