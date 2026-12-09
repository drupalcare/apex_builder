<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

/**
 * Trims text to fit a hard character cap without cutting mid-sentence.
 *
 * Used to guarantee that fields with a real limit (SEO meta, summary) fit,
 * since a model can overshoot a requested length.
 */
interface SentenceTrimmerInterface {

  /**
   * Trims text to at most the given number of characters.
   *
   * Prefers the last sentence boundary within the limit; falls back to the
   * last word boundary; never cuts mid-word.
   *
   * @param string $text
   *   The text to trim.
   * @param int $maxChars
   *   The maximum length in characters; 0 or negative means no limit.
   *
   * @return string
   *   The trimmed text.
   */
  public function trim(string $text, int $maxChars): string;

}
