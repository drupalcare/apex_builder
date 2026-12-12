<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The "gated download" resource field stays removed.
 *
 * `apex_resource_gated` promised a form before download, delivered by an
 * `apex_builder_form` sub-module that was never built, so the flag gated
 * nothing while the file stayed public. The owner ruled on 2026-10-11 to remove
 * it rather than build the gate, so no config, README or script may bring the
 * field, or the promise, back.
 *
 * CHANGELOG files are exempt: they record the removal by name. This file is
 * exempt because it names what it forbids.
 *
 * The minimum count is the control: "nothing mentions it" is satisfied by a
 * scan that read nothing.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
final class GatedResourceRemovedDriftTest extends TestCase {

  /**
   * The strings that would bring the field or its promise back.
   */
  private const FORBIDDEN = ['apex_resource_gated', 'apex_builder_form'];

  /**
   * The file types scanned: config, docs, and the demo-content scripts.
   */
  private const EXTENSIONS = ['yml', 'md', 'php', 'html'];

  /**
   * Fewer scanned files than this means the walk broke, not that it is clean.
   */
  private const MIN_FILES = 300;

  /**
   * No shipped config, README or script names the removed field.
   */
  public function testNothingNamesTheRemovedGatedField(): void {
    $root = dirname(__DIR__, 3);
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );

    $scanned = 0;
    $hits = [];
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo
        || !in_array(strtolower($file->getExtension()), self::EXTENSIONS, TRUE)
        || $file->getFilename() === 'CHANGELOG.md'
        || $file->getRealPath() === __FILE__
        || str_contains($file->getPathname(), '/node_modules/')
        || str_contains($file->getPathname(), '/vendor/')
        // A CI checkout holds the Drupal install inside the project folder.
        || str_starts_with($file->getPathname(), $root . '/web/')) {
        continue;
      }
      $scanned++;
      $contents = (string) file_get_contents($file->getPathname());
      foreach (self::FORBIDDEN as $needle) {
        if (str_contains($contents, $needle)) {
          $hits[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . $needle;
        }
      }
    }

    $this->assertGreaterThanOrEqual(self::MIN_FILES, $scanned, sprintf(
      'Scanned %d files, expected at least %d.',
      $scanned,
      self::MIN_FILES,
    ));
    $this->assertSame([], $hits, "The removed gated field is named in:\n  " . implode("\n  ", $hits));
  }

}
