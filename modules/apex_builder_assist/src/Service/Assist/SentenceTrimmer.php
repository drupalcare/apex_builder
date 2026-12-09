<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

/**
 * Trims text to a character cap at a sentence, then word, boundary.
 */
final class SentenceTrimmer implements SentenceTrimmerInterface {

  /**
   * {@inheritdoc}
   */
  public function trim(string $text, int $maxChars): string {
    $text = trim($text);
    if ($maxChars <= 0 || mb_strlen($text) <= $maxChars) {
      return $text;
    }

    $slice = mb_substr($text, 0, $maxChars);

    // Prefer everything up to the last sentence-ending punctuation.
    if (preg_match('/^(.*[.!?])/su', $slice, $matches) === 1) {
      return rtrim($matches[1]);
    }

    // Otherwise cut at the last word boundary to avoid a partial word.
    $lastSpace = mb_strrpos($slice, ' ');
    if ($lastSpace !== FALSE) {
      return rtrim(mb_substr($slice, 0, $lastSpace));
    }

    return rtrim($slice);
  }

}
