<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Service\Gateway;

/**
 * The seam every APEX Builder AI feature calls through.
 *
 * Wraps apex_ai_gateway's raw provider layer with the two things it lacks:
 * provider
 * selection and structured (JSON) output. Assist and Compose depend on this
 * interface, never on apex_ai_gateway directly, so the suite stays
 * provider-agnostic.
 */
interface AiGatewayInterface {

  /**
   * Whether an AI provider is configured and ready to use.
   *
   * @return bool
   *   TRUE when a call would reach a provider; UIs should gate AI affordances
   *   on this.
   */
  public function isAvailable(): bool;

  /**
   * Sends a text prompt and returns the model's text response.
   *
   * @param string $systemPrompt
   *   The system prompt that sets model behavior.
   * @param string $userPrompt
   *   The user prompt with the actual request.
   *
   * @return string
   *   The model's response text.
   *
   * @throws \RuntimeException
   *   When no provider is available or the provider call fails.
   */
  public function complete(string $systemPrompt, string $userPrompt): string;

  /**
   * Sends a prompt and returns a decoded JSON object from the response.
   *
   * Appends structured-output instructions, parses the response, and retries
   * once with a corrective instruction if the first response is not valid
   * JSON. Domain validation of the returned shape is the caller's job.
   *
   * @param string $systemPrompt
   *   The system prompt that sets model behavior.
   * @param string $userPrompt
   *   The user prompt with the actual request.
   *
   * @return array<string, mixed>
   *   The decoded JSON object.
   *
   * @throws \RuntimeException
   *   When no provider is available, a call fails, or the model does not
   *   return valid JSON after one retry.
   */
  public function completeJson(string $systemPrompt, string $userPrompt): array;

}
