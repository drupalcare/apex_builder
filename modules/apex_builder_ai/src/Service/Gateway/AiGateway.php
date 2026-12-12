<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Service\Gateway;

use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;
use Drupal\apex_builder_ai\Exception\AiFailure;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Psr\Log\LoggerInterface;

/**
 * Provider-agnostic gateway over apex_ai_gateway for APEX Builder AI features.
 *
 * Adds the two capabilities apex_ai_gateway's provider layer lacks: it selects
 * the
 * active provider, and it coaxes and validates structured JSON output with a
 * single corrective retry.
 */
final class AiGateway implements AiGatewayInterface {

  /**
   * Appended to the system prompt to request a bare JSON object.
   */
  private const JSON_INSTRUCTION = "\n\nRespond with a single valid JSON "
    . 'object only. Do not include prose, explanation, or markdown code '
    . 'fences.';

  /**
   * Appended to the user prompt on the corrective retry.
   */
  private const JSON_RETRY_INSTRUCTION = "\n\nYour previous response could not "
    . 'be parsed as JSON. Respond again with ONLY a single valid JSON object '
    . '— no prose, no markdown code fences.';

  /**
   * The flood-control event name for AI provider calls.
   */
  private const FLOOD_EVENT = 'apex_builder_ai.request';

  /**
   * Maximum AI provider calls one user may make per window.
   *
   * Each provider call (including a JSON corrective retry) counts once, so this
   * bounds per-user AI cost/abuse without blocking normal editing. Generous by
   * design; the goal is a ceiling, not a quota.
   */
  private const MAX_CALLS_PER_WINDOW = 60;

  /**
   * The rate-limit window, in seconds.
   */
  private const WINDOW_SECONDS = 3600;

  /**
   * Constructs an AiGateway.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\ProviderSelectorInterface $providerSelector
   *   Resolves the active AI provider.
   * @param \Drupal\apex_builder_ai\Service\Gateway\JsonResponseParserInterface $jsonParser
   *   Recovers a JSON object from a model response.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_builder_ai logger channel.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Core flood control, used to cap AI calls per user.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, for the per-user flood identifier.
   */
  public function __construct(
    private readonly ProviderSelectorInterface $providerSelector,
    private readonly JsonResponseParserInterface $jsonParser,
    private readonly LoggerInterface $logger,
    private readonly FloodInterface $flood,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->providerSelector->isAvailable();
  }

  /**
   * {@inheritdoc}
   */
  public function complete(string $systemPrompt, string $userPrompt): string {
    $this->enforceRateLimit();

    $provider = $this->providerSelector->select();
    if (!$provider instanceof AiProviderInterface) {
      throw new AiGatewayException(
        AiFailure::NotConfigured,
        'No AI provider is configured or available.',
      );
    }

    try {
      return $provider->call($systemPrompt, $userPrompt);
    }
    catch (AiGatewayException $e) {
      throw $e;
    }
    catch (\Throwable $e) {
      // The provider layer only throws \RuntimeException with the raw driver
      // message embedded; classify it so callers show a safe message.
      throw AiGatewayException::fromProviderError($e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function completeJson(string $systemPrompt, string $userPrompt): array {
    $system = $systemPrompt . self::JSON_INSTRUCTION;

    $decoded = $this->jsonParser->parse(
      $this->complete($system, $userPrompt)
    );
    if ($decoded !== NULL) {
      return $decoded;
    }

    // One corrective retry: the first response was not decodable JSON.
    $this->logger->warning(
      'AI response was not valid JSON; retrying once with a corrective prompt.'
    );
    $decoded = $this->jsonParser->parse(
      $this->complete($system, $userPrompt . self::JSON_RETRY_INSTRUCTION)
    );
    if ($decoded === NULL) {
      throw new AiGatewayException(
        AiFailure::BadResponse,
        'The AI did not return valid JSON after one retry.',
      );
    }

    return $decoded;
  }

  /**
   * Caps AI provider calls per user, throwing when the window is exhausted.
   *
   * Every provider call routes through complete(), so this one guard covers
   * Assist, Compose, and taxonomy tagging. Registered per user, it bounds the
   * cost a single account can run up against the site's own AI key.
   *
   * @throws \Drupal\apex_builder_ai\Exception\AiGatewayException
   *   When the current user has exceeded MAX_CALLS_PER_WINDOW in the window.
   */
  private function enforceRateLimit(): void {
    $identifier = 'user:' . $this->currentUser->id();
    if (!$this->flood->isAllowed(self::FLOOD_EVENT, self::MAX_CALLS_PER_WINDOW, self::WINDOW_SECONDS, $identifier)) {
      throw new AiGatewayException(
        AiFailure::RateLimited,
        'Per-user AI request rate limit exceeded.',
      );
    }
    $this->flood->register(self::FLOOD_EVENT, self::WINDOW_SECONDS, $identifier);
  }

}
