<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The README names every AI tool this module actually registers.
 *
 * The sibling `apex_ai_bridge` README once disagreed with its own code and
 * tables, leaving write tools undocumented. The plugin attributes own the
 * roster; the README prose is the copy that cannot be deleted, so this asserts
 * it still matches.
 *
 * It reads source rather than reflecting: the FunctionCall attribute is
 * declared by `drupal/ai`, optional for unit tests, and reflection would skip
 * silently where `ai` is absent.
 *
 * @see \Drupal\Tests\apex_ai_bridge\Unit\ToolRosterDriftTest
 */
#[Group('apex_builder_ai_bridge')]
final class ToolRosterDriftTest extends TestCase {

  /**
   * Where this module's AI tool plugins live.
   */
  private const PLUGIN_DIR = __DIR__ . '/../../../src/Plugin/AiFunctionCall';

  /**
   * This module's README.
   */
  private const README = __DIR__ . '/../../../README.md';

  /**
   * Every tool name this module declares, read from the plugin attributes.
   *
   * @return list<string>
   *   The declared function names.
   */
  private function declaredToolNames(): array {
    $names = [];

    foreach ((array) glob(self::PLUGIN_DIR . '/*.php') as $file) {
      if (!is_string($file)) {
        continue;
      }

      $source = @file_get_contents($file);

      if ($source === FALSE) {
        continue;
      }

      if (preg_match('/function_name:\s*[\'"]([a-z0-9_]+)[\'"]/', $source, $m) === 1) {
        $names[] = $m[1];
      }
    }

    sort($names);

    return $names;
  }

  /**
   * The control: the scan finds the tools that exist.
   *
   * Otherwise every assertion below passes on an empty list; a pattern that
   * excludes the id's group-prefix colon once matched zero tools.
   */
  public function testTheScanFindsTheTools(): void {
    $names = $this->declaredToolNames();

    self::assertGreaterThanOrEqual(7, count($names), sprintf(
      'Only %d tool(s) were discovered under %s. The scan is wrong, so every '
      . 'other assertion in this class is passing on an empty list.',
      count($names),
      realpath(self::PLUGIN_DIR) ?: self::PLUGIN_DIR,
    ));

    // A known positive.
    self::assertContains('apex_compose_page', $names, 'The headline tool was not found by the scan.');
  }

  /**
   * The README names every tool that is registered.
   */
  public function testTheReadmeNamesEveryTool(): void {
    $readme = @file_get_contents(self::README);
    self::assertIsString($readme, 'The README could not be read.');

    $missing = [];

    foreach ($this->declaredToolNames() as $name) {
      if (!str_contains($readme, $name)) {
        $missing[] = $name;
      }
    }

    self::assertSame([], $missing, sprintf(
      "%d registered tool(s) are not named anywhere in the README:\n  %s\n\n"
      . 'The plugin attributes are the owner. Add the tool to the README '
      . 'rather than removing it from here.',
      count($missing),
      implode("\n  ", $missing),
    ));
  }

  /**
   * The README does not promise a tool this module no longer registers.
   *
   * A documented tool that does not exist is an instruction a model will try
   * to follow.
   */
  public function testTheReadmeInventsNoTool(): void {
    $readme = @file_get_contents(self::README);
    self::assertIsString($readme, 'The README could not be read.');

    $declared = $this->declaredToolNames();
    $invented = [];

    // Only names shaped like this module's tools are candidates, so prose
    // mentioning a sibling module's tool is not counted as an invention.
    preg_match_all('/\bapex_(?:compose|assist|check|describe|list)_[a-z0-9_]+/', $readme, $m);

    foreach (array_unique($m[0]) as $name) {
      if (!in_array($name, $declared, TRUE)) {
        $invented[] = $name;
      }
    }

    sort($invented);

    self::assertSame([], $invented, sprintf(
      "The README names %d tool(s) this module does not register:\n  %s",
      count($invented),
      implode("\n  ", $invented),
    ));
  }

}
