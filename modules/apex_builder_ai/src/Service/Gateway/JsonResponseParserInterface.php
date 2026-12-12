<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Service\Gateway;

/**
 * Extracts a JSON object from a raw AI model response.
 *
 * The apex_ai_gateway module has no structured-output mode, so models often
 * wrap JSON
 * in prose or markdown code fences. This parser recovers the JSON object from
 * that noise.
 */
interface JsonResponseParserInterface {

  /**
   * Extracts and decodes the first JSON object in a model response.
   *
   * @param string $response
   *   Raw model output, possibly wrapped in prose or ```json fences.
   *
   * @return array<string, mixed>|null
   *   The decoded JSON object as an associative array, or NULL when the
   *   response contains no decodable JSON object.
   */
  public function parse(string $response): ?array;

}
