<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * APEX Builder tests declare their PHPUnit metadata as attributes only.
 *
 * The walk covers every tests/ directory in the project: the parent module
 * and each sub-module under modules/.
 *
 * PHPUnit 11 deprecates metadata in doc-comments and PHPUnit 12 ignores it, so
 * a test grouped or scoped only by a doc-comment tag silently drops out of its
 * group. Drupal core moved to attributes for the same reason. A test copied
 * from an older neighbor would bring the doc-comment form back; this walk
 * stops that.
 *
 * Only real doc-comment tokens are read (token_get_all()), so a tag named in a
 * string or an ordinary comment is not a hit.
 *
 * Two controls keep the scan honest: the minimum file count ("no hits" from a
 * walk that read nothing is not clean), and a known-bad fixture that the same
 * detector must flag.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class TestMetadataAttributeDriftTest extends TestCase {

  /**
   * The doc-comment tags PHPUnit reads as test metadata.
   *
   * Each has an attribute equivalent in PHPUnit\Framework\Attributes.
   */
  private const METADATA_TAGS = [
    'after',
    'afterClass',
    'backupGlobals',
    'backupStaticAttributes',
    'backupStaticProperties',
    'before',
    'beforeClass',
    'covers',
    'coversClass',
    'coversDefaultClass',
    'coversFunction',
    'coversNothing',
    'dataProvider',
    'depends',
    'doesNotPerformAssertions',
    'excludeGlobalVariableFromBackup',
    'excludeStaticPropertyFromBackup',
    'group',
    'large',
    'medium',
    'postCondition',
    'preCondition',
    'preserveGlobalState',
    'requires',
    'runInSeparateProcess',
    'runTestsInSeparateProcesses',
    'small',
    'test',
    'testWith',
    'testdox',
    'ticket',
    'uses',
    'usesClass',
    'usesFunction',
    'withoutErrorHandler',
  ];

  /**
   * Fewer scanned files than this means the walk broke, not that it is clean.
   */
  private const MIN_FILES = 75;

  /**
   * No test file anywhere in modules/apex_builder uses doc-comment metadata.
   */
  public function testNoDocCommentTestMetadata(): void {
    $root = dirname(__DIR__, 3);
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );

    $scanned = 0;
    $hits = [];
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo
        || strtolower($file->getExtension()) !== 'php'
        || !str_contains($file->getPathname(), '/tests/')
        || str_contains($file->getPathname(), '/node_modules/')
        || str_contains($file->getPathname(), '/vendor/')
        // A CI checkout holds the Drupal install inside the project folder.
        || str_starts_with($file->getPathname(), $root . '/web/')) {
        continue;
      }
      $scanned++;
      $relative = substr($file->getPathname(), strlen($root) + 1);
      foreach (self::findMetadataTags((string) file_get_contents($file->getPathname())) as $hit) {
        $hits[] = $relative . ':' . $hit;
      }
    }

    $this->assertGreaterThanOrEqual(self::MIN_FILES, $scanned, sprintf(
      'Scanned %d files, expected at least %d.',
      $scanned,
      self::MIN_FILES,
    ));
    sort($hits);
    $this->assertSame([], $hits, "Doc-comment test metadata; use a PHPUnit attribute instead:\n  " . implode("\n  ", $hits));
  }

  /**
   * The detector flags doc-comment metadata and ignores everything else.
   */
  public function testDetectorControl(): void {
    $fixture = <<<'PHP'
      <?php
      // An ordinary comment naming @group is not metadata.
      /**
       * A class doc-comment.
       *
       * @group example
       *
       * @coversNothing
       */
      final class Example {

        /**
         * A method doc-comment.
         *
         * @dataProvider provider
         * @see https://example.com/@group
         * @param string $group
         *   Not metadata.
         */
        public function testOne(string $group): void {
          $s = '@covers in a string is not metadata';
        }

      }
      PHP;

    $this->assertSame(
      ['6 @group', '8 @coversNothing', '15 @dataProvider'],
      self::findMetadataTags($fixture),
    );
  }

  /**
   * Finds PHPUnit metadata tags inside doc-comment tokens.
   *
   * @param string $source
   *   PHP source code.
   *
   * @return list<string>
   *   One "<line> @<tag>" entry per hit, in source order.
   */
  private static function findMetadataTags(string $source): array {
    $pattern = '/^\s*\*?\s*@(' . implode('|', self::METADATA_TAGS) . ')\b/';
    $hits = [];
    foreach (token_get_all($source) as $token) {
      if (!is_array($token) || $token[0] !== T_DOC_COMMENT) {
        continue;
      }
      foreach (explode("\n", $token[1]) as $offset => $line) {
        if (preg_match($pattern, $line, $match)) {
          $hits[] = ($token[2] + $offset) . ' @' . $match[1];
        }
      }
    }
    return $hits;
  }

}
