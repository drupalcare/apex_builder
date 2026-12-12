<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every AI tool this module ships checks a permission before it acts.
 *
 * Nothing upstream gates a tool: contrib's `FunctionCallBase` has no access
 * method and the `FunctionCall` attribute has no permission property, so a
 * tool is gated only if it says so itself. The tools expose structure, never
 * content, including section modules present on disk but not enabled.
 *
 * It reads source rather than reflecting, because `drupal/ai` is optional for
 * unit tests and reflection would skip silently where `ai` is absent.
 *
 * It accepts three spellings: two tools gate inline (`AssistField`,
 * `ComposePage`) and five use `PermissionGateTrait`. Consolidating the inline
 * gates would change user-visible refusal wording and is a separate change.
 *
 * @see \Drupal\Tests\apex_ai_bridge\Unit\ToolRosterDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
final class ToolGateDriftTest extends TestCase {

  /**
   * Where this module's AI tool plugins live.
   */
  private const PLUGIN_DIR = __DIR__ . '/../../../src/Plugin/AiFunctionCall';

  /**
   * The lowest plausible tool count, as a floor under every assertion here.
   */
  private const MINIMUM_TOOLS = 7;

  /**
   * Every shipped tool checks a permission, in one of the three spellings.
   */
  public function testEveryToolChecksPermission(): void {
    $ungated = [];
    $scanned = 0;

    foreach ((array) glob(self::PLUGIN_DIR . '/*.php') as $file) {
      if (!is_string($file)) {
        continue;
      }

      $source = @file_get_contents($file);

      if ($source === FALSE) {
        continue;
      }

      $scanned++;

      if (!$this->checksPermission($source)) {
        $ungated[] = basename($file);
      }
    }

    // Control: a mis-pointed glob yields zero offenders and checks nothing.
    self::assertGreaterThanOrEqual(
      self::MINIMUM_TOOLS,
      $scanned,
      sprintf(
        'Only %d plugin file(s) scanned under %s. The scan is wrong, so the '
        . 'assertion below is passing on an empty list.',
        $scanned,
        realpath(self::PLUGIN_DIR) ?: self::PLUGIN_DIR,
      ),
    );

    sort($ungated);

    self::assertSame([], $ungated, sprintf(
      "%d tool(s) run without checking any permission:\n  %s\n\n"
      . 'Nothing upstream gates a tool: contrib FunctionCallBase has no access '
      . 'method and the FunctionCall attribute has no permission property. Add '
      . 'the check to the tool itself, through PermissionGateTrait.',
      count($ungated),
      implode("\n  ", $ungated),
    ));
  }

  /**
   * The detector knows all three spellings, and is not fooled by prose.
   *
   * The positive and negative controls: the assertion above passes vacuously
   * if the detector matches nothing, and for the wrong reason if everything.
   */
  public function testTheDetectorKnowsEverySpellingAndIgnoresProse(): void {
    $unless_any_of = 'if ($this->refusedUnlessAnyOf([\'view apex '
      . 'builder content model\'])) { return; }';
    $refused_for = 'if ($this->refusedFor(\'use apex builder ai assist\')) '
      . '{ return; }';
    $inline = 'if (!$this->currentUser->hasPermission('
      . '\'use apex builder ai compose\')) { return; }';
    $gated = [
      'refusedUnlessAnyOf' => $unless_any_of,
      'refusedFor' => $refused_for,
      'inline hasPermission' => $inline,
    ];

    foreach ($gated as $spelling => $body) {
      self::assertTrue(
        $this->checksPermission('<?php ' . $body),
        sprintf('The "%s" spelling must register as a gate.', $spelling),
      );
    }

    self::assertFalse(
      $this->checksPermission(
        '<?php public function execute(): void { $this->setOutput(\'x\'); }',
      ),
      'A tool with no gate must be caught.',
    );

    // A docblock mentioning a permission is not a check; the detector strips
    // comments first.
    self::assertFalse(
      $this->checksPermission(
        "<?php\n/**\n * Requires the 'use apex builder ai assist' permission.\n"
        . " */\npublic function execute(): void { \$this->setOutput('x'); }",
      ),
      'A comment claiming a permission is not a permission check.',
    );
  }

  /**
   * Whether source checks a permission, in any spelling this module uses.
   *
   * @param string $source
   *   The PHP source of one tool class.
   *
   * @return bool
   *   TRUE when the source performs a permission check in real code.
   */
  private function checksPermission(string $source): bool {
    $code = '';

    foreach (token_get_all($source) as $token) {
      if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], TRUE)) {
        continue;
      }

      $code .= is_array($token) ? $token[1] : $token;
    }

    return str_contains($code, 'refusedUnlessAnyOf(')
      || str_contains($code, 'refusedFor(')
      || str_contains($code, 'hasPermission(');
  }

}
