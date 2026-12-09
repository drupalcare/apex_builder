<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Service\Gateway;

/**
 * Recovers a JSON object from a noisy AI model response.
 *
 * Strips a surrounding markdown code fence when present, isolates the outer
 * `{ ... }` object, and decodes it. Returns NULL rather than throwing so the
 * gateway can decide whether to retry.
 */
final class JsonResponseParser implements JsonResponseParserInterface {

  /**
   * {@inheritdoc}
   */
  public function parse(string $response): ?array {
    $json = $this->isolateObject($response);
    if ($json === NULL) {
      return NULL;
    }

    try {
      $decoded = json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return NULL;
    }

    // Require a JSON object (associative array). A top-level JSON array is
    // valid JSON but never a valid page spec / structured response here.
    if (!is_array($decoded)) {
      return NULL;
    }
    if ($decoded !== [] && array_is_list($decoded)) {
      return NULL;
    }

    /** @var array<string, mixed> $decoded */
    return $decoded;
  }

  /**
   * Isolates the outer JSON object substring from raw model output.
   *
   * @param string $response
   *   Raw model output.
   *
   * @return string|null
   *   The `{ ... }` substring, or NULL when none is present.
   */
  private function isolateObject(string $response): ?string {
    $text = trim($response);

    // Prefer the contents of a fenced code block when one is present.
    if (
      str_contains($text, '```')
      && preg_match('/```(?:json)?\s*(.+?)\s*```/is', $text, $matches) === 1
    ) {
      $text = trim($matches[1]);
    }

    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === FALSE || $end === FALSE || $end < $start) {
      return NULL;
    }

    return substr($text, $start, $end - $start + 1);
  }

}
