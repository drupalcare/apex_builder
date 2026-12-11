<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every media-feature query in this project names a value the spec has.
 *
 * `Drupal\Tests\apex\Unit\MediaFeatureValueDriftTest` holds the evidence (the
 * negation table and invalid controls). apex_builder is a separate
 * drupal.org project, so that pin cannot reach these files.
 *
 * The defect: `prefers-contrast` accepts `no-preference | less | more |
 * custom`, not `high`, and an invalid media query is computed as `not all`,
 * so a high-contrast override written with `high` never matches.
 *
 * The stylelint runner in `modules/apex/scripts/stylelint-eslint-local.sh`
 * builds its fixture from `git ls-files modules/apex`, so it lints none of
 * this project.
 *
 * The control floor equals the real count, 3, so a deleted stylesheet fails
 * on purpose; raise it if a fourth arrives.
 *
 * Comments are stripped before scanning, since prose quoting the broken value
 * to explain it is correct.
 */
#[Group('apex_builder')]
final class MediaFeatureValueDriftTest extends TestCase {

  /**
   * The values each media feature the suite uses actually accepts.
   *
   * Each value was probed in Chrome rather than trusted.
   *
   * `prefers-color-scheme` is listed although this project uses none: the
   * allowlist is the shared contract.
   *
   * `@media print` is a media type rather than a feature, so it is absent. The
   * bare boolean form `(prefers-contrast)` carries nothing to check and is not
   * matched. Dimension features such as `min-width` take a length, so an
   * allowlist is the wrong instrument.
   */
  private const VALID_VALUES = [
    'prefers-contrast' => ['no-preference', 'less', 'more', 'custom'],
    'prefers-reduced-motion' => ['no-preference', 'reduce'],
    'forced-colors' => ['none', 'active'],
    'prefers-color-scheme' => ['light', 'dark'],
  ];

  /**
   * How many media-feature query sites this project is known to have.
   *
   * Doubles as the count control: a scan finding fewer is looking in the wrong
   * place, not proving the project shed its overrides.
   */
  private const EXPECTED_SITES = 9;

  /**
   * No stylesheet here names a value the feature does not have.
   */
  public function testEveryMediaFeatureValueIsReal(): void {
    $bad = [];
    $sites = 0;

    foreach ($this->styleSheets() as $file) {
      $css = $this->stripComments((string) file_get_contents($file));
      // Derived from the allowlist's keys, so no second edit is needed.
      $names = implode('|', array_map(
        static fn (string $f): string => preg_quote($f, '/'),
        array_keys(self::VALID_VALUES),
      ));
      preg_match_all(
        '/(' . $names . ')\s*:\s*([a-zA-Z-]+)/',
        $css,
        $matches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
      );

      foreach ($matches as $match) {
        $sites++;
        $feature = $match[1][0];
        $value = $match[2][0];
        if (in_array($value, self::VALID_VALUES[$feature], TRUE)) {
          continue;
        }
        $line = substr_count(substr($css, 0, (int) $match[1]), "\n") + 1;
        $bad[] = $this->relative($file) . ':' . $line . ' -> "' . $value . '"';
      }
    }

    $this->assertGreaterThanOrEqual(
      self::EXPECTED_SITES,
      $sites,
      sprintf(
        'Expected at least %d media-feature query sites in apex_builder, '
        . 'found %d. A smaller number means this scan is looking in the wrong '
        . 'place, or a stylesheet lost an override PATCH 002 requires of it.',
        self::EXPECTED_SITES,
        $sites,
      ),
    );

    $this->assertSame([], $bad, sprintf(
      "%d media quer(ies) name a value their feature does not have. Media "
      . "Queries 4 is explicit: an unknown feature name or value \"results in "
      . "the value unknown\", and such a query \"must be replaced with not "
      . "all\" -- so the block never applies.\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * Comment stripping removes prose without eating the rules beside it.
   *
   * A too-greedy `stripComments()` would make the test above scan nothing and
   * pass.
   */
  public function testCommentStrippingKeepsRealRules(): void {
    $sample = <<<'CSS'
    /* A comment mentioning prefers-contrast: high, which is prose. */
    @media (prefers-contrast: more) {
      .a { color: red; }
    }
    CSS;

    $stripped = $this->stripComments($sample);

    $this->assertStringNotContainsString('high', $stripped);
    $this->assertStringContainsString('prefers-contrast: more', $stripped);
  }

  /**
   * CSS with its comments removed, so prose is never graded as a rule.
   *
   * @param string $css
   *   The file contents.
   *
   * @return string
   *   The same string with every comment replaced by newline-preserving
   *   whitespace, so reported line numbers stay true.
   */
  private function stripComments(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn (array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css,
    );
  }

  /**
   * Every stylesheet this project ships.
   *
   * Excludes `tests/`, where a fixture may hold a deliberately broken query,
   * and `node_modules/`, which is not ours.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function styleSheets(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      // A CI checkout holds the Drupal install inside the project folder.
      if (str_contains($path, '/tests/') || str_contains($path, '/node_modules/')
        || str_starts_with($path, $root . '/web/') || str_starts_with($path, $root . '/vendor/')) {
        continue;
      }
      if (str_ends_with($path, '.css')) {
        $found[] = $path;
      }
    }

    return $found;
  }

  /**
   * A path relative to the project root, for readable failure messages.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relative(string $file): string {
    return str_replace(dirname(__DIR__, 3) . '/', '', $file);
  }

}
