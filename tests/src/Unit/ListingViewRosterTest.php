<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins the three-way agreement between listable bundles and their listings.
 *
 * THE RULE, one sentence: a bundle is listable exactly when it ships a
 * `compact` view display, and every listable bundle has exactly one
 * `views.view.apex_vl_<bundle>` shipped by the same sub-module and filtered to
 * itself.
 *
 * Three facts must agree across different config files (and modules): the
 * compact display ("these rows can appear in a list"), the listing View
 * ("here is the list") and the View's bundle filter ("a list of this").
 *
 * - A listable bundle with no listing View ships a `compact` display nothing
 *   renders, leaving the type with no index page.
 * - A listing View for a bundle with no compact display falls back to
 *   `default`, rendering full nodes.
 * - A View filtered to the wrong bundle loads and renders the wrong content
 *   without any report.
 *
 * Ten, not twelve: `apex_page` and `apex_landing_page` appear in no listing
 * and ship no compact display or per-bundle View. The expected set is derived
 * from the compact displays, so an eleventh listable bundle fails until its
 * listing exists.
 *
 * The two generic Views (`apex_vl_categorised`, `apex_vl_tagged`) carry no
 * bundle filter and are asserted separately; the parent ships them because
 * one config object serving every bundle cannot be owned by one of them.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class ListingViewRosterTest extends TestCase {

  /**
   * The generic listings, which serve every bundle and filter to none.
   */
  private const GENERIC_VIEWS = ['apex_vl_categorised', 'apex_vl_tagged'];

  /**
   * Named allowance: a second, non-bundle-named View of a listable bundle.
   *
   * Maps view id => the one bundle it must still filter to.
   *
   * `apex_vl_faq_index` is the FAQ accordion index (Lead decision P1d-b 1b):
   * a deliberate SECOND view of apex_faq, using the vvja accordion style,
   * next to the card/row/compact listing `apex_vl_faq`. Its name is not
   * `apex_vl_<bundle>`, so it cannot sit in the one-view-per-bundle roster;
   * it is still held to its bundle filter by the second test.
   */
  private const NAMED_EXTRA_VIEWS = [
    'apex_vl_faq_index' => 'apex_faq',
    // "Events here" on a location page (content types v2): a second view of
    // apex_event, held to its bundle filter like the FAQ index.
    'apex_vl_location_events' => 'apex_event',
  ];

  /**
   * Named allowance: a bundle with a compact display but no index page.
   *
   * Maps bundle => reason. apex_page ships card/row/compact (content types v2,
   * lead decision D15) so a page can appear in related lists and blocks, but a
   * list of every basic page is not a page a site needs.
   */
  private const LISTABLE_WITHOUT_INDEX = [
    'apex_page' => 'compact for embedding in related lists; no index page (D15)',
  ];

  /**
   * Every listable bundle has its own listing View, filtered to itself.
   */
  public function testEveryListableBundleHasItsOwnListing(): void {
    $listable = $this->listableBundles();
    $views = array_diff_key($this->perBundleViews(), self::NAMED_EXTRA_VIEWS);

    $this->assertGreaterThanOrEqual(10, count($listable), sprintf(
      'Found %d bundles with a compact display, expected at least 10. Fewer '
      . 'means this scan has stopped matching, not that the module stopped '
      . 'shipping them -- and the comparison below would then pass on a short '
      . 'list.',
      count($listable),
    ));
    $this->assertGreaterThanOrEqual(10, count($views), sprintf(
      'Found %d per-bundle listing Views, expected at least 10.',
      count($views),
    ));

    $expected = array_map(
      static fn (string $bundle): string
        => 'apex_vl_' . substr($bundle, strlen('apex_')),
      $listable,
    );
    sort($expected);
    $actual = array_keys($views);
    sort($actual);

    $this->assertSame($expected, $actual, sprintf(
      "The listable bundles and the per-bundle listing Views disagree.\n"
      . "  bundles with a compact display: %s\n"
      . "  per-bundle listing Views:       %s\n\n"
      . 'A listable bundle with no View has an index page nowhere; a View for '
      . 'a bundle with no compact display renders its rows through a display '
      . 'mode that does not exist, and core falls back to full nodes.',
      implode(', ', $expected),
      implode(', ', $actual),
    ));
  }

  /**
   * Every per-bundle listing filters to exactly one bundle: its own.
   *
   * A View pointed at the wrong bundle loads and renders, showing the wrong
   * content.
   */
  public function testEveryListingFiltersToItsOwnBundle(): void {
    $problems = [];
    $checked = 0;

    foreach ($this->perBundleViews() as $id => $path) {
      $checked++;
      $expected = self::NAMED_EXTRA_VIEWS[$id]
        ?? 'apex_' . substr($id, strlen('apex_vl_'));
      $filter = $this->bundleFilter($path);

      if ($filter === []) {
        $problems[] = $id . ': no bundle filter at all, so it lists every '
          . 'content type on the site';
        continue;
      }
      if ($filter !== [$expected]) {
        $problems[] = sprintf(
          '%s filters to %s but should filter to %s',
          $id,
          implode(' + ', $filter),
          $expected,
        );
      }
    }

    $this->assertGreaterThanOrEqual(10, $checked, sprintf(
      'Read %d listing Views, expected at least 10. Fewer means the filters '
      . 'stopped being parsed, not that they stopped disagreeing.',
      $checked,
    ));

    $this->assertSame([], $problems, sprintf(
      "These listings do not list what their name says:\n  %s",
      implode("\n  ", $problems),
    ));
  }

  /**
   * The generic listings are the parent's, and filter to no bundle.
   *
   * Shipped from a sub-module, a View serving every bundle would arrive only
   * when that bundle is enabled; given a bundle filter, it would stop
   * answering "things related to this page", whatever type.
   */
  public function testTheGenericListingsBelongToTheParentAndFilterNothing(): void {
    foreach (self::GENERIC_VIEWS as $id) {
      $path = $this->projectRoot() . '/config/optional/views.view.' . $id
        . '.yml';
      $this->assertFileExists($path, sprintf(
        '%s is not shipped by the parent. A listing that serves every content '
        . 'type cannot be owned by one of them -- from a sub-module it would '
        . 'arrive only when that single bundle was enabled.',
        $id,
      ));

      $this->assertSame([], $this->bundleFilter($path), sprintf(
        '%s carries a bundle filter. It exists to answer "things related to '
        . 'THIS page" across every content type, and a bundle filter silently '
        . 'narrows it to one.',
        $id,
      ));

      $duplicates = glob($this->projectRoot()
        . '/modules/*/config/optional/views.view.' . $id . '.yml') ?: [];
      $this->assertSame([], $duplicates, sprintf(
        '%s is also shipped by a sub-module, which would collide with the '
        . "parent's copy on install:\n  %s",
        $id,
        implode("\n  ", $duplicates),
      ));
    }
  }

  /**
   * Bundles that ship a `compact` view display, i.e. can appear in a listing.
   *
   * @return list<string>
   *   Bundle machine names, sorted.
   */
  private function listableBundles(): array {
    $bundles = [];
    $pattern = $this->projectRoot()
      . '/modules/*/config/optional/core.entity_view_display.node.*.compact.yml';
    foreach (glob($pattern) ?: [] as $path) {
      $parts = explode('.', basename($path, '.yml'));
      // core.entity_view_display.node.<bundle>.compact: the bundle is the
      // part before the mode.
      $bundle = $parts[count($parts) - 2];
      if (!isset(self::LISTABLE_WITHOUT_INDEX[$bundle])) {
        $bundles[] = $bundle;
      }
    }
    sort($bundles);

    return $bundles;
  }

  /**
   * Every per-bundle listing View, excluding the generic ones.
   *
   * @return array<string, string>
   *   View id => absolute path.
   */
  private function perBundleViews(): array {
    $views = [];
    $pattern = $this->projectRoot()
      . '/modules/*/config/optional/views.view.apex_vl_*.yml';
    foreach (glob($pattern) ?: [] as $path) {
      $id = substr(basename($path, '.yml'), strlen('views.view.'));
      if (!in_array($id, self::GENERIC_VIEWS, TRUE)) {
        $views[$id] = $path;
      }
    }
    ksort($views);

    return $views;
  }

  /**
   * The bundles a View's default display filters to.
   *
   * @param string $path
   *   Absolute path to a views.view.*.yml.
   *
   * @return list<string>
   *   Bundle machine names, or an empty list when there is no bundle filter.
   */
  private function bundleFilter(string $path): array {
    $data = Yaml::parseFile($path);
    $value = $data['display']['default']['display_options']['filters']['type']['value']
      ?? NULL;

    return is_array($value) ? array_values(array_keys($value)) : [];
  }

  /**
   * The apex_builder project root.
   *
   * @return string
   *   Absolute path.
   */
  private function projectRoot(): string {
    // tests/src/Unit -> tests/src -> tests -> project root.
    return dirname(__DIR__, 3);
  }

}
