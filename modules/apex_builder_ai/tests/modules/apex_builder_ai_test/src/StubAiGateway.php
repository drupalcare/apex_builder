<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_test;

use Drupal\apex_builder_ai\Exception\AiFailure;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;

/**
 * A deterministic stub gateway for interactive tests.
 *
 * Returns fixed, valid-shaped responses based on the system/user prompt so the
 * AI panels can be exercised in a browser without a real provider — no cost, no
 * flakiness. It never asserts quality; it just makes the flow work.
 *
 * When a prompt contains FAIL_TRIGGER it throws a classified
 * AiGatewayException carrying provider-shaped detail, so tests can exercise the
 * error-UX path (categorized message shown, raw detail logged, not leaked).
 */
final class StubAiGateway implements AiGatewayInterface {

  /**
   * Prompt sentinel that makes the stub throw a classified quota failure.
   */
  public const FAIL_TRIGGER = 'APEX_STUB_FAIL_QUOTA';

  /**
   * Raw technical detail the failure carries; must never reach the UI.
   */
  public const LEAK_CANARY = 'https://leak.invalid/v1 APEX_STUB_CANARY';

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function complete(string $systemPrompt, string $userPrompt): string {
    $this->failIfTriggered($userPrompt);
    return 'Stub response.';
  }

  /**
   * {@inheritdoc}
   */
  public function completeJson(string $systemPrompt, string $userPrompt): array {
    $this->failIfTriggered($userPrompt);

    // Compose page spec.
    if (str_contains($systemPrompt, 'APEX Compose')) {
      return [
        'sections' => [
          [
            'bundle' => 'hero_bundle',
            'fields' => [
              'pb_content_title' => 'Stub headline',
              'pb_content_body' => 'Stub intro copy.',
            ],
          ],
        ],
      ];
    }

    // Taxonomy suggestions: one term for each free-tagging field, none for
    // fixed fields (no existing terms in a fresh test site).
    if (str_contains($systemPrompt, 'suggest taxonomy')) {
      $out = [];
      foreach (preg_split('/\R/', $systemPrompt) ?: [] as $line) {
        if (preg_match('/"([a-z0-9_]+)".*free tagging/i', $line, $m)) {
          $out[$m[1]] = ['Stub tag'];
        }
      }
      return $out;
    }

    // Document generation: a stub value for every requested field.
    $out = [];
    if (preg_match_all('/- "([a-z0-9_]+)":/i', $userPrompt, $matches)) {
      foreach ($matches[1] as $field) {
        $out[$field] = 'Stub ' . str_replace('_', ' ', $field) . '.';
      }
    }

    return $out;
  }

  /**
   * Throws a classified failure when a prompt carries the sentinel.
   *
   * @param string $prompt
   *   The prompt to inspect for FAIL_TRIGGER.
   */
  private function failIfTriggered(string $prompt): void {
    if (str_contains($prompt, self::FAIL_TRIGGER)) {
      throw new AiGatewayException(
        AiFailure::QuotaExceeded,
        'stub provider error 429 too many requests ' . self::LEAK_CANARY,
      );
    }
  }

}
