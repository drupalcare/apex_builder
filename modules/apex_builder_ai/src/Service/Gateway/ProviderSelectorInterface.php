<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Service\Gateway;

use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;

/**
 * Selects the AI provider APEX Builder should use for a request.
 *
 * The apex_ai_gateway module ships two provider services (Claude, OpenAI) but
 * no
 * service that resolves the "active" one from configuration. This selector
 * fills that gap:
 * it reads the configured preference, checks availability, and falls back to
 * the other provider when the preferred one has no key.
 */
interface ProviderSelectorInterface {

  /**
   * Selects the configured, available AI provider.
   *
   * @return \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface|null
   *   The provider to use, or NULL when neither provider is available.
   */
  public function select(): ?AiProviderInterface;

  /**
   * Whether any AI provider is configured and ready to use.
   *
   * @return bool
   *   TRUE when a provider with a resolvable API key is available.
   */
  public function isAvailable(): bool;

}
