<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_article\Unit;

use Drupal\apex_builder_article\ReadingTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The reading time is derived from the body's words.
 */
#[Group('apex_builder')]
#[CoversClass(ReadingTime::class)]
final class ReadingTimeTest extends TestCase {

  /**
   * Empty and tag-only bodies have no reading time.
   */
  public function testNoWordsIsZero(): void {
    $this->assertSame(0, ReadingTime::minutes(''));
    $this->assertSame(0, ReadingTime::minutes('<p>  </p><br>&nbsp;'));
  }

  /**
   * Any text is at least one minute, and it rounds up.
   */
  public function testRoundsUpWithMinimumOne(): void {
    $this->assertSame(1, ReadingTime::minutes('<p>Five words in one paragraph.</p>'));
    $this->assertSame(1, ReadingTime::minutes($this->words(200)));
    $this->assertSame(2, ReadingTime::minutes($this->words(201)));
    $this->assertSame(6, ReadingTime::minutes($this->words(1150)));
  }

  /**
   * Markup and entities are not counted as words.
   */
  public function testMarkupIsNotCounted(): void {
    $html = '<h2>Title</h2><ul><li><strong>one</strong></li><li><a href="https://example.org/a-very-long-url">two</a></li></ul>&amp;';
    // "Title one two &" is four words: the & from &amp; counts, tags do not.
    $this->assertSame(1, ReadingTime::minutes($html));
    $this->assertSame(ReadingTime::minutes(str_repeat('<p>word</p>', 400)), ReadingTime::minutes(str_repeat('word ', 400)));
  }

  /**
   * A body of the given word count, wrapped in paragraphs.
   */
  private function words(int $count): string {
    return '<p>' . implode(' ', array_fill(0, $count, 'word')) . '</p>';
  }

}
