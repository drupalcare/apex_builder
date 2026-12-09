<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Service\Gateway;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\apex_builder_ai\Exception\AiFailure;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_ai\Service\Gateway\JsonResponseParserInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Psr\Log\LoggerInterface;

/**
 * Answers APEX Builder's AI gateway from drupal/ai, or hands back to apex_ai_gateway.
 *
 * The sibling of apex_ai_bridge's DrupalAiGateway, one seam over: the decorated
 * module owns the contract, this class owns one behavior, and everything else
 * is handed back to `$inner`.
 *
 * This seam, not the parent's: `apex_builder_ai.services.yml:12-13` injects
 * `@apex_ai_gateway.provider.claude` and `.openai` directly, so Compose and
 * Assist never pass through `apex_ai_gateway.gateway`.
 *
 * Three facts are `private const` on the decorated class and unreadable from
 * outside: the two JSON-coaxing instructions and the per-user flood budget.
 * The copies here are pinned by `ApexBuilderAiContractDriftTest`, which reads
 * the originals by reflection. `AiGateway::complete()` opens with the private
 * `enforceRateLimit()` (AiGateway.php:89); using the same flood event name
 * makes both paths share one 60-calls-per-hour budget.
 *
 * @package Drupal\apex_builder_ai_bridge\Service\Gateway
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DrupalAiBuilderGateway implements AiGatewayInterface {

  /**
   * The drupal/ai operation type this gateway maps onto.
   */
  private const OPERATION_TYPE = 'chat';

  /**
   * Tag passed to drupal/ai so its logging can attribute the call.
   */
  private const CALL_TAG = 'apex_builder_ai_bridge';

  /**
   * The flood event name, identical to the decorated gateway's.
   *
   * Both transports share one budget per user. Pinned against
   * AiGateway::FLOOD_EVENT by the drift test.
   */
  private const FLOOD_EVENT = 'apex_builder_ai.request';

  /**
   * Maximum provider calls per user per window.
   *
   * Pinned against AiGateway::MAX_CALLS_PER_WINDOW by the drift test.
   */
  private const MAX_CALLS_PER_WINDOW = 60;

  /**
   * The rate-limit window, in seconds.
   *
   * Pinned against AiGateway::WINDOW_SECONDS by the drift test.
   */
  private const WINDOW_SECONDS = 3600;

  /**
   * Appended to the system prompt to request a bare JSON object.
   *
   * Pinned against AiGateway::JSON_INSTRUCTION by the drift test, so Compose
   * behaves the same on either transport.
   */
  private const JSON_INSTRUCTION = "\n\nRespond with a single valid JSON "
    . 'object only. Do not include prose, explanation, or markdown code '
    . 'fences.';

  /**
   * Appended to the user prompt on the corrective retry.
   *
   * Pinned against AiGateway::JSON_RETRY_INSTRUCTION by the drift test.
   */
  private const JSON_RETRY_INSTRUCTION = "\n\nYour previous response could not "
    . 'be parsed as JSON. Respond again with ONLY a single valid JSON object '
    . '— no prose, no markdown code fences.';

  /**
   * Constructs a DrupalAiBuilderGateway.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $inner
   *   The decorated apex_builder_ai gateway, still wired to apex_ai_gateway's
   *   providers. Every path drupal/ai cannot serve is handed back to it.
   * @param \Drupal\ai\AiProviderPluginManager $providerManager
   *   The `ai.provider` service (ai.services.yml:5).
   * @param \Drupal\apex_builder_ai\Service\Gateway\JsonResponseParserInterface $jsonParser
   *   The suite's own parser, a public service, so it keeps a single owner.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_builder_ai_bridge log channel.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Core flood control, for the shared per-user cap.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, for the flood identifier.
   */
  public function __construct(
    private readonly AiGatewayInterface $inner,
    private readonly AiProviderPluginManager $providerManager,
    private readonly JsonResponseParserInterface $jsonParser,
    private readonly LoggerInterface $logger,
    private readonly FloodInterface $flood,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->drupalAiDefault() !== NULL || $this->inner->isAvailable();
  }

  /**
   * {@inheritdoc}
   */
  public function complete(string $systemPrompt, string $userPrompt): string {
    $default = $this->drupalAiDefault();

    // The inner gateway enforces its own cap; applying it here too would
    // register one call twice against the shared budget.
    if ($default === NULL) {
      return $this->inner->complete($systemPrompt, $userPrompt);
    }

    $this->enforceRateLimit();

    try {
      return $this->callDrupalAi($default, $systemPrompt, $userPrompt);
    }
    catch (AiGatewayException $e) {
      throw $e;
    }
    catch (\Throwable $e) {
      $this->logger->error('drupal/ai request failed: @message', [
        '@message' => $e->getMessage(),
      ]);

      throw AiGatewayException::fromProviderError($e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function completeJson(string $systemPrompt, string $userPrompt): array {
    // Delegate the whole orchestration rather than running this retry loop
    // over inner->complete(); the inner completeJson() owns that behavior.
    if ($this->drupalAiDefault() === NULL) {
      return $this->inner->completeJson($systemPrompt, $userPrompt);
    }

    $system = $systemPrompt . self::JSON_INSTRUCTION;

    $decoded = $this->jsonParser->parse(
      $this->complete($system, $userPrompt)
    );
    if ($decoded !== NULL) {
      return $decoded;
    }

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
   * Sends one prompt through drupal/ai and returns its text.
   *
   * @param array{provider_id: string, model_id: string} $default
   *   The resolved drupal/ai provider and model.
   * @param string $systemPrompt
   *   Instruction text that sets the model's behavior.
   * @param string $userPrompt
   *   The request itself.
   *
   * @return string
   *   The model's reply text.
   *
   * @throws \Drupal\apex_builder_ai\Exception\AiGatewayException
   *   When the reply is streamed or empty.
   */
  private function callDrupalAi(
    array $default,
    string $systemPrompt,
    string $userPrompt,
  ): string {
    $input = new ChatInput([new ChatMessage('user', $userPrompt)]);
    if ($systemPrompt !== '') {
      $input->setSystemPrompt($systemPrompt);
    }

    $output = $this->providerManager
      ->createInstance($default['provider_id'])
      ->chat($input, $default['model_id'], [self::CALL_TAG]);

    $normalized = $output->getNormalized();

    if (!$normalized instanceof ChatMessage) {
      throw new AiGatewayException(
        AiFailure::BadResponse,
        'drupal/ai returned a streamed response to a non-streamed request.',
      );
    }

    $text = $normalized->getText();

    // Empty is an error: a silent empty response is indistinguishable from a
    // model with nothing to say.
    if ($text === '') {
      throw new AiGatewayException(
        AiFailure::BadResponse,
        'Empty response from AI provider.',
      );
    }

    return $text;
  }

  /**
   * Caps calls per user against the budget shared with apex_builder_ai.
   *
   * @throws \Drupal\apex_builder_ai\Exception\AiGatewayException
   *   When the current user has exhausted the window.
   */
  private function enforceRateLimit(): void {
    $identifier = 'user:' . $this->currentUser->id();

    if (!$this->flood->isAllowed(
      self::FLOOD_EVENT,
      self::MAX_CALLS_PER_WINDOW,
      self::WINDOW_SECONDS,
      $identifier,
    )) {
      throw new AiGatewayException(
        AiFailure::RateLimited,
        'Per-user AI request rate limit exceeded.',
      );
    }

    $this->flood->register(
      self::FLOOD_EVENT,
      self::WINDOW_SECONDS,
      $identifier,
    );
  }

  /**
   * The drupal/ai chat provider and model, when one is genuinely configured.
   *
   * Not `AiProviderPluginManager::getSetProvider()`: it indexes the NULL
   * returned on an unconfigured site (AiProviderPluginManager.php:441 over
   * :155-156), as apex_ai_bridge's DrupalAiGateway explains.
   *
   * @return array{provider_id: string, model_id: string}|null
   *   The provider and model, or NULL when drupal/ai cannot answer.
   */
  private function drupalAiDefault(): ?array {
    if (!$this->providerManager
      ->hasProvidersForOperationType(self::OPERATION_TYPE, TRUE)) {
      return NULL;
    }

    $default = $this->providerManager
      ->getDefaultProviderForOperationType(self::OPERATION_TYPE);

    if (!is_array($default)) {
      return NULL;
    }

    $providerId = $default['provider_id'] ?? NULL;
    $modelId = $default['model_id'] ?? NULL;

    if (!is_string($providerId) || $providerId === ''
      || !is_string($modelId) || $modelId === '') {
      return NULL;
    }

    return ['provider_id' => $providerId, 'model_id' => $modelId];
  }

}
