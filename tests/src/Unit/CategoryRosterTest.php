<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins which bundles carry apex_category, and why the two exceptions exist.
 *
 * THE RULE, one sentence: `apex_category` belongs on every bundle a visitor
 * browses as a set, which is all twelve content types except `apex_faq` and
 * `apex_testimonial` -- the two pure records. They compose nothing, they are
 * rendered *inside* a page rather than browsed, and the site migration already
 * downgrades them for exactly that reason. Blueprint and evidence:
 * docs/planning/APEX-SITE-CATEGORIES.md § 5.
 *
 * No other gate asks whether a field is on the right bundles, and a new
 * sub-module copied from a neighbor would inherit that neighbor's answer.
 *
 * It reads the config the module ships, so it fails when a file is added or
 * deleted in the wrong column. It says nothing about a live site, since
 * config/optional is installed once; `scripts/category-roster-verify.sh`
 * asks running sites and derives the expected answer from these same files.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class CategoryRosterTest extends TestCase {

  /**
   * The bundles that deliberately do NOT carry apex_category.
   *
   * The one copy of the rule that cannot be derived: the files say which
   * bundles lack the field, only a person can say which should. Named here so
   * removing it from a thirteenth bundle fails loudly.
   */
  private const PURE_RECORDS = ['apex_faq', 'apex_testimonial'];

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
   * Every bundle carries apex_category except the two pure records.
   */
  public function testEveryBrowsableBundleCarriesCategory(): void {
    $bundles = $this->bundles();
    $this->assertNotSame([], $bundles,
      'No node.type file was found under ' . $this->moduleRoot
      . '/modules. The glob has stopped matching and this test was about to '
      . 'pass on an empty list.');

    $missing = [];
    $unexpected = [];
    foreach ($bundles as $bundle) {
      $has = $this->hasCategoryInstance($bundle);
      $should = !in_array($bundle, self::PURE_RECORDS, TRUE);
      if ($should && !$has) {
        $missing[] = $bundle;
      }
      if (!$should && $has) {
        $unexpected[] = $bundle;
      }
    }

    $this->assertSame([], $missing, sprintf(
      "These bundles are browsed as a set and have no apex_category:\n  %s\n"
      . 'Add field.field.node.<bundle>.apex_category.yml, or add the bundle '
      . 'to PURE_RECORDS and say in the docblock why it composes nothing.',
      implode("\n  ", $missing),
    ));

    $this->assertSame([], $unexpected, sprintf(
      "These bundles are pure records and should not carry apex_category:\n"
      . "  %s\nA record is rendered inside a page, never browsed as a set, so "
      . 'a category on it classifies something no visitor navigates to.',
      implode("\n  ", $unexpected),
    ));
  }

  /**
   * The exception list names bundles that exist.
   *
   * A typo in PURE_RECORDS would silently widen the rule: the misspelled name
   * matches no bundle, so nothing is excused.
   */
  public function testTheExceptionsAreRealBundles(): void {
    $bundles = $this->bundles();
    foreach (self::PURE_RECORDS as $bundle) {
      $this->assertContains($bundle, $bundles, sprintf(
        'PURE_RECORDS names "%s", which is not a bundle this module ships. '
        . 'An exception for a bundle that does not exist excuses nothing and '
        . 'reports nothing.',
        $bundle,
      ));
    }
  }

  /**
   * Every instance targets the curated vocabulary, single-valued.
   *
   * One term from a curated list makes it a category rather than a second tag
   * field; `auto_create` would let an editor mint a category by mistyping.
   */
  public function testEveryInstanceKeepsTheCuratedContract(): void {
    $paths = glob($this->moduleRoot
      . '/modules/*/config/optional/field.field.node.*.apex_category.yml') ?: [];
    $this->assertNotSame([], $paths,
      'No apex_category instance file was found, which contradicts the module '
      . 'shipping the field.');

    foreach ($paths as $path) {
      $name = basename($path, '.yml');
      $data = Yaml::parseFile($path);
      $handler = $data['settings']['handler_settings'] ?? [];

      $this->assertSame(
        ['apex_tx_category' => 'apex_tx_category'],
        $handler['target_bundles'] ?? [],
        $name . ' does not target apex_tx_category. A category pointing at the '
        . 'free-tagging vocabulary is the exact confusion the roster exists to '
        . 'end.',
      );

      $this->assertFalse(
        $handler['auto_create'] ?? TRUE,
        $name . ' has auto_create on. Categories are curated; a typo would '
        . 'become a new one.',
      );
    }

    $storage = Yaml::parseFile($this->moduleRoot
      . '/config/optional/field.storage.node.apex_category.yml');
    $this->assertSame(1, $storage['cardinality'] ?? NULL,
      'The apex_category storage is not single-valued. Cardinality is what '
      . 'separates a category from a tag, and every consumer assumes it.');
  }

  /**
   * Each instance appears on its bundle's default form and view display.
   *
   * A field on no display can be neither set by an editor nor seen by a
   * visitor.
   */
  public function testEveryInstanceIsOnItsDefaultDisplays(): void {
    $missing = [];
    foreach ($this->bundles() as $bundle) {
      if (!$this->hasCategoryInstance($bundle)) {
        continue;
      }
      foreach (['entity_form_display', 'entity_view_display'] as $kind) {
        $paths = glob($this->moduleRoot . '/modules/*/config/optional/core.'
          . $kind . '.node.' . $bundle . '.default.yml') ?: [];
        $display = $paths === [] ? [] : Yaml::parseFile($paths[0]);
        if (!isset($display['content']['apex_category'])) {
          $missing[] = $bundle . ' / ' . $kind;
        }
      }
    }

    $this->assertSame([], $missing, sprintf(
      "apex_category exists on these bundles but is not on the display:\n  %s",
      implode("\n  ", $missing),
    ));
  }

  /**
   * Every bundle the module ships, read from its node.type file.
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
   * Whether a bundle ships an apex_category field instance.
   *
   * @param string $bundle
   *   The bundle machine name.
   *
   * @return bool
   *   TRUE when an instance file exists for the bundle.
   */
  private function hasCategoryInstance(string $bundle): bool {
    $pattern = $this->moduleRoot . '/modules/*/config/optional/field.field.node.'
      . $bundle . '.apex_category.yml';

    return glob($pattern) !== [];
  }

}
