<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every stylesheet that can act on them carries all four required queries.
 *
 * Its sibling `MediaFeatureValueDriftTest` pins the value of each query; a
 * new CSS file with no contrast block at all would pass that test and still
 * violate the rule that every CSS file includes `prefers-reduced-motion`,
 * `prefers-contrast: more`, `forced-colors: active` and `print`.
 *
 * apex_builder is a separate drupal.org project, so the apex copy of this pin
 * cannot reach these files. The apex copy holds the reasoning about derived
 * exemptions.
 *
 * The exemption rule is carried over though unused: a file is exempt when it
 * has no declaration any of the four queries could act on (zero declarations,
 * only custom properties, or only `@property` descriptors).
 *
 * Vendored files are excluded outright: `apex_font/assets` and
 * `apex_animation/assets` are third-party and byte-pinned by
 * `BundledFontLicenceDriftTest`.
 */
#[Group('apex_builder')]
final class RequiredMediaQueryPresenceTest extends TestCase {

  /**
   * The four required queries, as they appear in source.
   *
   * Matched as substrings of comment-stripped CSS. The value each carries is
   * `MediaFeatureValueDriftTest`'s job, so `prefers-contrast` has no `: more`.
   */
  private const REQUIRED = [
    'prefers-reduced-motion',
    'prefers-contrast',
    'forced-colors',
    '@media print',
  ];

  /**
   * Descriptors that appear inside `@property` and are not real declarations.
   */
  private const AT_PROPERTY_DESCRIPTORS = [
    'syntax',
    'inherits',
    'initial-value',
  ];

  /**
   * Files exempt despite having declarations, keyed to the reason each states.
   *
   * Empty on purpose; the emptiness is asserted below. An exemption added here
   * must name a phrase the file itself still contains, so deleting the
   * justification breaks the build.
   *
   * @var array<string, string>
   */
  private const EXEMPT_WITH_REASON = [];

  /**
   * Every stylesheet with something to style carries all four queries.
   */
  public function testRequiredQueriesArePresent(): void {
    $missing = [];
    $required = 0;
    $exempt = 0;

    foreach ($this->styleSheets() as $file) {
      $relative = $this->relative($file);
      $css = $this->stripComments((string) file_get_contents($file));

      if ($this->namedExemption($relative) !== NULL) {
        $exempt++;
        continue;
      }
      if (!$this->hasActionableDeclaration($css)) {
        $exempt++;
        continue;
      }

      $required++;
      $absent = array_values(array_filter(
        self::REQUIRED,
        static fn (string $needle): bool => !str_contains($css, $needle),
      ));
      if ($absent !== []) {
        $missing[] = $relative . ' -> missing ' . implode(', ', $absent);
      }
    }

    // Two controls, guarding opposite directions: a scan that read nothing,
    // and an exemption rule that swallowed the whole tree.
    $this->assertGreaterThanOrEqual(
      3,
      $required,
      sprintf(
        'Only %d stylesheet(s) were graded as requiring the four queries, and '
        . 'this project ships 3. Either this scan is looking in the wrong '
        . 'place or the exemption rule has widened to swallow real files -- '
        . 'both of which make a pass here meaningless.',
        $required,
      ),
    );
    // Nothing qualifies today, so anything exempted is a file that quietly
    // stopped being graded.
    $this->assertSame(
      0,
      $exempt,
      sprintf(
        '%d file(s) were exempted. Nothing in this project qualifies today, '
        . 'so an exemption means a stylesheet has lost every declaration the '
        . 'four queries could act on -- or that the rule has drifted. Decide '
        . 'which, rather than letting the count move on its own.',
        $exempt,
      ),
    );

    $this->assertSame([], $missing, sprintf(
      "%d stylesheet(s) omit a media query PATCH 002 requires of every CSS "
      . "file that has something to style. If one of these genuinely needs "
      . "none, say so in its docblock and add it to EXEMPT_WITH_REASON -- an "
      . "exemption with no stated reason is the thing this test exists to "
      . "prevent.\n  %s",
      count($missing),
      implode("\n  ", $missing),
    ));
  }

  /**
   * The named exemption still carries the reasoning it was granted for.
   *
   * An exemption whose justification has been deleted cannot be reviewed.
   */
  public function testNamedExemptionsStillStateTheirReason(): void {
    // A foreach over an empty list asserts nothing (PHPUnit flags it risky),
    // so the empty case is an assertion of its own.
    $this->assertLessThanOrEqual(
      1,
      count(self::EXEMPT_WITH_REASON),
      'This project has grown more than one exempt stylesheet. Each one is a '
      . 'file that ships without the accessibility overrides PATCH 002 '
      . 'requires, so read the reason each states before raising this bound.',
    );

    foreach (self::EXEMPT_WITH_REASON as $suffix => $phrase) {
      $matches = array_values(array_filter(
        $this->styleSheets(),
        static fn (string $f): bool => str_ends_with($f, $suffix),
      ));

      $this->assertCount(1, $matches, sprintf(
        'Expected exactly one file ending "%s". An exemption whose target has '
        . 'moved or been deleted stops exempting anything and starts reading '
        . 'as a rule nobody broke.',
        $suffix,
      ));

      $this->assertStringContainsString(
        $phrase,
        (string) file_get_contents($matches[0]),
        sprintf(
          '%s is exempt from PATCH 002\'s four media queries, and the docblock '
          . 'that justified it no longer says "%s". Restore the reasoning, or '
          . 'drop the exemption and add the queries -- a stated reason is a '
          . 'witness, and this one is the only thing standing between an '
          . 'exemption and a hole.',
          $suffix,
          $phrase,
        ),
      );
    }
  }

  /**
   * Whether the CSS declares anything the four queries could act on.
   *
   * @param string $css
   *   Comment-stripped stylesheet contents.
   *
   * @return bool
   *   TRUE when at least one declaration is neither a custom property nor an
   *   `@property` descriptor.
   */
  private function hasActionableDeclaration(string $css): bool {
    preg_match_all('/([a-zA-Z-]+)\s*:/', $css, $matches);

    foreach ($matches[1] as $property) {
      if (str_starts_with($property, '--')) {
        continue;
      }
      if (in_array($property, self::AT_PROPERTY_DESCRIPTORS, TRUE)) {
        continue;
      }

      return TRUE;
    }

    return FALSE;
  }

  /**
   * The reason a path is exempt by name, or NULL.
   *
   * @param string $relative
   *   The path relative to the suite root.
   *
   * @return string|null
   *   The required reason phrase, or NULL when not named.
   */
  private function namedExemption(string $relative): ?string {
    foreach (self::EXEMPT_WITH_REASON as $suffix => $phrase) {
      if (str_ends_with($relative, $suffix)) {
        return $phrase;
      }
    }

    return NULL;
  }

  /**
   * CSS with its comments removed, so prose is never graded as a rule.
   *
   * A docblock can name the queries to explain why a file carries none, so a
   * scan reading comments would wrongly pass that file.
   *
   * @param string $css
   *   The file contents.
   *
   * @return string
   *   The same string with comments replaced by newline-preserving whitespace.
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
   * Every stylesheet this suite authored.
   *
   * Excludes `tests/`, `node_modules/`, and `assets/` -- see the class
   * docblock for why vendored files are out of scope rather than exempt.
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
      if (str_contains($path, '/tests/')
        || str_contains($path, '/node_modules/')
        || str_contains($path, '/assets/')
        // A CI checkout holds the Drupal install inside the project folder.
        || str_starts_with($path, $root . '/web/')
        || str_starts_with($path, $root . '/vendor/')) {
        continue;
      }
      if (str_ends_with($path, '.css')) {
        $found[] = $path;
      }
    }

    return $found;
  }

  /**
   * A path relative to the suite root, for readable failure messages.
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
