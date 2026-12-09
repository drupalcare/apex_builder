<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Unit\Service\Assist;

use Drupal\apex_builder_assist\Service\Assist\SentenceTrimmer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests trimming text to a character cap without cutting mid-sentence.
 */
#[Group('apex_builder_assist')]
#[CoversClass(SentenceTrimmer::class)]
final class SentenceTrimmerTest extends TestCase {

  /**
   * The trimmer under test.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\SentenceTrimmer
   */
  private SentenceTrimmer $trimmer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->trimmer = new SentenceTrimmer();
  }

  /**
   * Text within the cap is returned unchanged (trimmed of whitespace).
   */
  public function testUnderCapUnchanged(): void {
    $this->assertSame(
      'A short summary.',
      $this->trimmer->trim('  A short summary.  ', 100)
    );
  }

  /**
   * A zero or negative cap disables trimming.
   */
  public function testNoCapDisablesTrimming(): void {
    $text = 'This is quite a long sentence that would otherwise be cut.';
    $this->assertSame($text, $this->trimmer->trim($text, 0));
  }

  /**
   * Over the cap, trimming stops at the last full sentence within it.
   */
  public function testTrimsToLastSentence(): void {
    $text = 'First sentence here. Second sentence here. Third goes over.';
    // 44 chars covers the first two sentences but not the third.
    $this->assertSame(
      'First sentence here. Second sentence here.',
      $this->trimmer->trim($text, 44)
    );
  }

  /**
   * The sentence branch is what runs — not the word-boundary fallback.
   *
   * `testTrimsToLastSentence` uses text where both branches return the same
   * string, so it cannot tell them apart. This input discriminates: with a
   * 12-char cap the slice is `"One. Two thr"`; the sentence branch returns
   * `"One."`, the word branch would return `"One. Two"`.
   */
  public function testSentenceBoundaryBeatsTheWordFallback(): void {
    $this->assertSame(
      'One.',
      $this->trimmer->trim('One. Two three four', 12),
      'Trimming stopped at a word boundary rather than the sentence end. The '
      . 'sentence branch is the point of this class -- the word fallback '
      . 'exists only for text with no sentence terminator at all.',
    );
  }

  /**
   * With no sentence boundary in range, it cuts at a word boundary.
   */
  public function testFallsBackToWordBoundary(): void {
    $text = 'One two three four five six seven eight nine ten';
    $result = $this->trimmer->trim($text, 18);
    $this->assertLessThanOrEqual(18, strlen($result));
    // Never ends mid-word.
    $this->assertStringEndsNotWith('thre', $result);
    $this->assertSame('One two three', $result);
  }

}
