<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Keeps human-facing counts in sync with what the suite actually ships.
 *
 * The info.yml description and README advertise "N content types" and "N view
 * modes". Those numbers are documentation derived from code — the content
 * sub-modules and the entity_view_mode config are the source of truth. Prose
 * counts rot silently: this suite already shipped "8 content types, 5 view
 * modes" long after it grew to 12 and 10. This test fails the moment a count
 * in the docs disagrees with the shipped config, so the docs cannot drift
 * again without someone noticing.
 *
 * Filesystem-only (no Drupal bootstrap): it counts config files and greps the
 * two doc strings.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class DocumentationDriftTest extends TestCase {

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
   * The advertised content-type count matches the shipped sub-modules.
   */
  public function testContentTypeCountMatchesShippedSubModules(): void {
    $actual = $this->contentTypeCount();
    $this->assertGreaterThan(0, $actual, 'No content types found.');

    $info = $this->fileContents('apex_builder.info.yml');
    $readme = $this->fileContents('README.md');

    $this->assertSame($actual, $this->firstInt($info, '/(\d+) content types/'),
      'info.yml advertises a content-type count that no longer matches the '
      . 'number of node types shipped by the content sub-modules.');
    $this->assertSame($actual, $this->firstInt($readme, '/(\d+) pre-built content types/'),
      'README advertises a content-type count that no longer matches the '
      . 'number of node types shipped by the content sub-modules.');
  }

  /**
   * The advertised view-mode count matches the shipped view-mode config.
   */
  public function testViewModeCountMatchesShippedConfig(): void {
    $actual = $this->viewModeCount();
    $this->assertGreaterThan(0, $actual, 'No view-mode config found.');

    $info = $this->fileContents('apex_builder.info.yml');
    $this->assertSame($actual, $this->firstInt($info, '/(\d+) view modes/'),
      'info.yml advertises a view-mode count that no longer matches the '
      . 'number of core.entity_view_mode.node.* config files.');
  }

  /**
   * Counts the shipped content types (one node.type config per sub-module).
   *
   * A "content type" is a node type, so counting node.type config is the
   * source of truth — independent of how the sub-module dirs are grouped.
   *
   * @return int
   *   The number of node types the suite ships.
   */
  private function contentTypeCount(): int {
    $pattern = $this->moduleRoot
      . '/modules/apex_builder_*/config/optional/node.type.*.yml';
    return count(glob($pattern) ?: []);
  }

  /**
   * Counts declared node view modes across the whole suite.
   *
   * @return int
   *   The number of view-mode config files.
   */
  private function viewModeCount(): int {
    // View-mode config lives in any module's config/{optional,install} dir.
    // PHP glob() has no recursive '**', so match the two known depths.
    $suite = glob(
      $this->moduleRoot . '/config/*/core.entity_view_mode.node.*.yml'
    ) ?: [];
    $subModules = glob(
      $this->moduleRoot
      . '/modules/apex_builder_*/config/*/core.entity_view_mode.node.*.yml'
    ) ?: [];
    return count($suite) + count($subModules);
  }

  /**
   * Reads a file relative to the module root.
   *
   * @param string $relative
   *   The path relative to the module root.
   *
   * @return string
   *   The file contents.
   */
  private function fileContents(string $relative): string {
    return (string) file_get_contents($this->moduleRoot . '/' . $relative);
  }

  /**
   * Extracts the first captured integer for a pattern, failing if absent.
   *
   * @param string $subject
   *   The text to search.
   * @param string $pattern
   *   A regex with one capture group around the number.
   *
   * @return int
   *   The captured integer.
   */
  private function firstInt(string $subject, string $pattern): int {
    $this->assertSame(1, preg_match($pattern, $subject, $m), sprintf(
      'Expected the documentation to contain a number matching %s.', $pattern
    ));
    return (int) $m[1];
  }

}
