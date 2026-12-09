<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

/**
 * Turns a plain-language brief into a raw page-spec JSON structure.
 *
 * This is the only AI-calling piece of Compose: it assembles the system prompt
 * from the section catalog and asks the model to lay out a page. It performs no
 * validation — the returned array is untrusted and must go through the
 * SpecValidator before it can be built.
 */
interface SpecGeneratorInterface {

  /**
   * Whether an AI provider is configured, so a brief can be generated.
   *
   * @return bool
   *   TRUE when generate() would reach a provider.
   */
  public function isAvailable(): bool;

  /**
   * Generates a raw page spec from a brief.
   *
   * Handles both an explicit brief ("an accordion with three panels, then a
   * call to action") and a goal brief ("a page that sells my consulting
   * service") — the model reads the intent and lays out sections accordingly.
   *
   * @param string $brief
   *   The user's description of the page they want.
   *
   * @return array<string, mixed>
   *   The decoded, still-untrusted AI response (expects a 'sections' list).
   *
   * @throws \RuntimeException
   *   When no provider is available or the model returns no valid JSON.
   */
  public function generate(string $brief): array;

}
