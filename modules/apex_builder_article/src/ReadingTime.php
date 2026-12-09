<?php

declare(strict_types=1);

namespace Drupal\apex_builder_article;

/**
 * Works out an article's reading time from its body.
 *
 * The article stores the minutes in apex_article_reading_time so listings and
 * Views can sort and filter on it, but nobody types the number: it is set on
 * every save (ApexBuilderArticleReadingTimeHooks), so it can never go stale
 * after an edit.
 */
final class ReadingTime {

  /**
   * Average adult reading speed for web prose, in words per minute.
   */
  public const WORDS_PER_MINUTE = 200;

  /**
   * The reading time of an HTML text, in whole minutes.
   *
   * @param string $html
   *   The body as stored (HTML).
   *
   * @return int
   *   0 when the text has no words, otherwise at least 1, rounded up.
   */
  public static function minutes(string $html): int {
    // Each tag becomes a space first: strip_tags() alone glues the last word
    // of one paragraph to the first word of the next ("<p>a</p><p>b</p>").
    $text = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $words = preg_split('/[\s\x{00A0}]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    $count = is_array($words) ? count($words) : 0;
    if ($count === 0) {
      return 0;
    }
    return max(1, (int) ceil($count / self::WORDS_PER_MINUTE));
  }

}
