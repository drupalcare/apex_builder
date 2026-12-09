<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai\Unit\Service\Gateway;

use Drupal\apex_builder_ai\Service\Gateway\JsonResponseParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests recovery of a JSON object from noisy model output.
 */
#[Group('apex_builder_ai')]
#[CoversClass(JsonResponseParser::class)]
final class JsonResponseParserTest extends TestCase {

  /**
   * The parser under test.
   *
   * @var \Drupal\apex_builder_ai\Service\Gateway\JsonResponseParser
   */
  private JsonResponseParser $parser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->parser = new JsonResponseParser();
  }

  /**
   * A bare JSON object decodes to an associative array.
   */
  public function testPlainObject(): void {
    $this->assertSame(
      ['title' => 'Home', 'count' => 3],
      $this->parser->parse('{"title":"Home","count":3}')
    );
  }

  /**
   * A JSON object inside a ```json fence is recovered.
   */
  public function testFencedJson(): void {
    $raw = "```json\n{\"title\":\"Home\"}\n```";
    $this->assertSame(['title' => 'Home'], $this->parser->parse($raw));
  }

  /**
   * A fence without a language tag is recovered.
   */
  public function testFenceWithoutLanguage(): void {
    $raw = "```\n{\"ok\":true}\n```";
    $this->assertSame(['ok' => TRUE], $this->parser->parse($raw));
  }

  /**
   * A JSON object surrounded by prose is recovered.
   */
  public function testProseWrapped(): void {
    $raw = "Sure! Here is the spec:\n{\"a\":1}\nLet me know if you need more.";
    $this->assertSame(['a' => 1], $this->parser->parse($raw));
  }

  /**
   * Nested objects survive the outer-brace isolation.
   */
  public function testNestedObject(): void {
    $this->assertSame(
      ['section' => ['type' => 'hero']],
      $this->parser->parse('{"section":{"type":"hero"}}')
    );
  }

  /**
   * Undecodable content returns NULL rather than throwing.
   */
  public function testInvalidJsonReturnsNull(): void {
    $this->assertNull($this->parser->parse('{ this is not json'));
  }

  /**
   * Text with no JSON object returns NULL.
   */
  public function testNoObjectReturnsNull(): void {
    $this->assertNull($this->parser->parse('just an apology, no json here'));
  }

  /**
   * The list guard is reached, and it rejects what only it can catch.
   *
   * `[1, 2, 3]` never reaches the `array_is_list()` guard:
   * `isolateObject()` returns NULL when there is no brace, so
   * `testTopLevelArrayRejected` only proves the extractor. Object syntax that
   * decodes to a list, `{"0":"a","1":"b"}`, is isolated and decoded to
   * `['a','b']`, which only the guard rejects.
   */
  public function testObjectSyntaxDecodingToListIsRejected(): void {
    $this->assertNull(
      $this->parser->parse('{"0":"a","1":"b"}'),
      'A JSON object whose keys are 0..n decodes to a PHP list, and a list is '
      . 'never a valid structured response here. If this returns an array, '
      . 'the array_is_list() guard has been removed or bypassed.',
    );
  }

  /**
   * A real object still parses, the control for the test above.
   *
   * Else a parser that rejected everything would pass that one.
   */
  public function testKeyedObjectStillParses(): void {
    $this->assertSame(['a' => 1], $this->parser->parse('{"a":1}'));
  }

  /**
   * A top-level JSON array is rejected, since a spec is always an object.
   */
  public function testTopLevelArrayRejected(): void {
    $this->assertNull($this->parser->parse('[1, 2, 3]'));
  }

  /**
   * An empty string returns NULL.
   */
  public function testEmptyStringReturnsNull(): void {
    $this->assertNull($this->parser->parse(''));
  }

}
