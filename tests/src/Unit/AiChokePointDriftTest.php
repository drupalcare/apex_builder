<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins that all AI traffic in this suite passes through one gateway.
 *
 * THE RULE, one sentence: `apex_builder_ai` is the only module here that talks
 * to `apex_ai_gateway`, and every consumer reaches it through
 * `AiGatewayInterface`.
 *
 * This is a security property: the gateway is where a prompt leaves the site
 * and a model's reply is turned back into something this suite trusts (output
 * sanitizing, JSON shape validation, error typing). A second path to
 * `apex_ai_gateway` is an unvalidated trust boundary. This test pins the
 * `modules/apex_builder_ai` README's claim that nothing outside it talks to
 * the gateway directly.
 *
 * The interface half matters separately: injecting the concrete `AiGateway`
 * works but removes the seam a decorator or test stub needs.
 *
 * The first test proves the scan can find references inside
 * `apex_builder_ai` before it may report a zero outside.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class AiChokePointDriftTest extends TestCase {

  /**
   * The module allowed to reach the provider layer.
   */
  private const GATEWAY_MODULE = 'apex_builder_ai';

  /**
   * Only apex_builder_ai reaches `apex_ai_gateway` at all.
   */
  public function testOnlyTheGatewayModuleTouchesTheProviderLayer(): void {
    // Positive control first: prove the pattern matches a known case.
    $inside = $this->filesMentioningApexAi(
      $this->projectRoot() . '/modules/' . self::GATEWAY_MODULE,
    );
    $this->assertGreaterThanOrEqual(3, count($inside), sprintf(
      'The scan found only %d files mentioning `apex_ai_gateway` inside %s, where the '
      . 'gateway, its provider selector and its services.yml all do. The '
      . 'pattern has stopped matching, so the zero it reports elsewhere would '
      . 'mean nothing.',
      count($inside),
      self::GATEWAY_MODULE,
    ));

    $outside = [];
    foreach ($this->shippedPhpAndServiceFiles() as $file) {
      if (str_contains($file, '/modules/' . self::GATEWAY_MODULE . '/')) {
        continue;
      }
      if ($this->mentionsApexAi($file)) {
        $outside[] = $this->shortPath($file);
      }
    }

    $this->assertSame([], $outside, sprintf(
      "These files reach the provider layer without going through the "
      . "gateway:\n  %s\n\n"
      . 'A second path to `apex_ai_gateway` is an unvalidated trust boundary, not a '
      . 'duplicated dependency. The gateway is where a model reply is checked '
      . 'before this suite believes it; a route around it works perfectly and '
      . 'skips that.',
      implode("\n  ", $outside),
    ));
  }

  /**
   * Every consumer type-hints the interface, never the concrete gateway.
   *
   * Injecting the class works but removes the seam a decorator or stub needs.
   */
  public function testConsumersDependOnTheInterfaceNotTheClass(): void {
    $consumers = [];
    $offenders = [];

    foreach ($this->shippedPhpAndServiceFiles() as $file) {
      if (str_contains($file, '/modules/' . self::GATEWAY_MODULE . '/')
        || !str_ends_with($file, '.php')) {
        continue;
      }
      $text = $this->codeOnly($file);

      if (str_contains($text, 'AiGatewayInterface')) {
        $consumers[] = $this->shortPath($file);
      }
      // The concrete class, matched without its `Interface` suffix.
      if (preg_match('/\bAiGateway\b(?!Interface)/', $text) === 1) {
        $offenders[] = $this->shortPath($file);
      }
    }

    $this->assertGreaterThanOrEqual(4, count($consumers), sprintf(
      'Found %d consumers of AiGatewayInterface, expected at least 4 (Assist '
      . 'has three services plus Compose). Fewer means this scan stopped '
      . 'reading them, and the offender list below would be empty for the '
      . 'wrong reason.',
      count($consumers),
    ));

    $this->assertSame([], $offenders, sprintf(
      "These consumers name the concrete gateway rather than its "
      . "interface:\n  %s",
      implode("\n  ", $offenders),
    ));
  }

  /**
   * The comment stripper removes prose and keeps code -- both directions.
   *
   * Without this, `stripComments()` could return an empty string and both
   * scans would report a spotless codebase. Inline fixtures keep the control
   * independent of real files.
   */
  public function testTheCommentStripperKeepsCodeAndDropsProse(): void {
    $php = <<<'PHP'
    <?php
    // apex_ai_gateway named in a line comment.
    /** apex_ai_gateway named in a docblock, and AiGateway too. */
    $service = 'apex_ai_gateway.gateway';
    PHP;

    $strippedPhp = $this->stripComments($php, FALSE);

    $this->assertStringNotContainsString(
      'line comment',
      $strippedPhp,
      'A line comment survived stripping, so both scans above are still '
      . 'reading prose and can fail an author for explaining themselves.',
    );
    $this->assertStringNotContainsString('docblock', $strippedPhp);
    $this->assertStringContainsString(
      "'apex_ai_gateway.gateway'",
      $strippedPhp,
      'The stripper removed real code. Every scan in front of it would then '
      . 'report zero findings on any input at all.',
    );

    $yaml = "services:\n  # bypasses apex_ai_gateway.provider.claude\n"
      . "  thing: '\@apex_ai_gateway.real_service'\n";
    $strippedYaml = $this->stripComments($yaml, TRUE);

    $this->assertStringNotContainsString('bypasses', $strippedYaml);
    $this->assertStringContainsString('apex_ai_gateway.real_service', $strippedYaml);
  }

  /**
   * The gateway service exists and is aliased to the interface.
   *
   * Without the alias the type-hints above resolve to nothing and every
   * consumer fails at container-compile time.
   */
  public function testTheGatewayIsRegisteredAndAliased(): void {
    $path = $this->projectRoot() . '/modules/' . self::GATEWAY_MODULE
      . '/' . self::GATEWAY_MODULE . '.services.yml';
    $this->assertFileExists($path);

    $services = Yaml::parseFile($path)['services'] ?? [];
    $this->assertIsArray($services);

    $this->assertArrayHasKey('apex_builder_ai.gateway', $services,
      'The gateway service is gone. Every consumer injects it by id.');

    $alias = 'Drupal\\apex_builder_ai\\Service\\Gateway\\AiGatewayInterface';
    $this->assertArrayHasKey($alias, $services, sprintf(
      'There is no `%s` alias. Without it the interface type-hints every '
      . 'consumer declares resolve to nothing, and the container fails to '
      . 'compile -- which is loud, but only once someone rebuilds it.',
      $alias,
    ));
  }

  /**
   * Every shipped PHP and services.yml file in the project.
   *
   * Tests are excluded: a test may construct the concrete gateway or stub the
   * provider.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function shippedPhpAndServiceFiles(): array {
    $root = $this->projectRoot();
    $found = [];

    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      $path = $file->getPathname();
      // A CI checkout holds the Drupal install inside the project folder.
      if (str_starts_with($path, $root . '/web/') || str_starts_with($path, $root . '/vendor/')) {
        continue;
      }
      if (str_contains($path, '/tests/') || str_contains($path, '/scripts/')) {
        continue;
      }
      if (str_ends_with($path, '.php') || str_ends_with($path, '.services.yml')) {
        $found[] = $path;
      }
    }
    sort($found);

    return $found;
  }

  /**
   * Files under a directory that mention the provider layer.
   *
   * @param string $directory
   *   Absolute path to scan.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function filesMentioningApexAi(string $directory): array {
    $found = [];
    foreach ($this->shippedPhpAndServiceFiles() as $file) {
      if (str_starts_with($file, $directory) && $this->mentionsApexAi($file)) {
        $found[] = $file;
      }
    }

    return $found;
  }

  /**
   * Whether a file references the provider layer in CODE.
   *
   * Whole-word `apex_ai_gateway`.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return bool
   *   TRUE when the file names the provider layer.
   */
  private function mentionsApexAi(string $file): bool {
    return preg_match(
      '/\bapex_ai_gateway\b/',
      $this->codeOnly($file),
    ) === 1;
  }

  /**
   * One file's CODE, with every comment removed.
   *
   * Both invariants are about what the code does, so a scan over the raw file
   * would wrongly flag modules that merely document the gateway in comments.
   *
   * PHP goes through `token_get_all()`, so comment boundaries are the
   * parser's. YAML uses `#` to end-of-line, which would also strip a `#` in a
   * quoted scalar; no services.yml here has one.
   *
   * @param string $file
   *   Absolute path to a .php or .yml file.
   *
   * @return string
   *   The file's content with comments removed.
   */
  private function codeOnly(string $file): string {
    return $this->stripComments(
      (string) file_get_contents($file),
      str_ends_with($file, '.yml'),
    );
  }

  /**
   * Removes comments from PHP or YAML source.
   *
   * @param string $text
   *   The source.
   * @param bool $isYaml
   *   TRUE to treat `#` as a comment opener, FALSE to tokenize as PHP.
   *
   * @return string
   *   The source without comments.
   */
  private function stripComments(string $text, bool $isYaml): string {
    if ($isYaml) {
      return (string) preg_replace('/#.*$/m', '', $text);
    }

    $code = '';
    foreach (token_get_all($text) as $token) {
      if (is_array($token)) {
        if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
          continue;
        }
        $code .= $token[1];
        continue;
      }
      $code .= $token;
    }

    return $code;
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

  /**
   * A path relative to the project root, for readable failure messages.
   *
   * @param string $path
   *   An absolute path inside the project.
   *
   * @return string
   *   The relative path.
   */
  private function shortPath(string $path): string {
    $root = $this->projectRoot() . '/';

    return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
  }

}
