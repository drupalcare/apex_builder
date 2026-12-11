<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Service\Gateway;

use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Resolves the active apex_ai_gateway provider from configuration.
 *
 * Reads the shared apex_ai_gateway.settings:ai_provider preference, returns
 * that
 * provider when it is available, and otherwise falls back to the other
 * provider so a single configured key is enough to work.
 */
final class ProviderSelector implements ProviderSelectorInterface {

  /**
   * Constructs a ProviderSelector.
   *
   * @param \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface $claudeProvider
   *   The Claude provider service.
   * @param \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface $openAiProvider
   *   The OpenAI provider service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, used to read the provider preference.
   */
  public function __construct(
    private readonly AiProviderInterface $claudeProvider,
    private readonly AiProviderInterface $openAiProvider,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function select(): ?AiProviderInterface {
    $preferred = (string) $this->configFactory
      ->get('apex_ai_gateway.settings')
      ->get('ai_provider');

    $provider = match ($preferred) {
      'openai' => $this->openAiProvider,
      default => $this->claudeProvider,
    };

    if ($provider->isAvailable()) {
      return $provider;
    }

    // The preferred provider has no key; fall back to the other one.
    $fallback = $provider === $this->claudeProvider
      ? $this->openAiProvider
      : $this->claudeProvider;

    return $fallback->isAvailable() ? $fallback : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->select() instanceof AiProviderInterface;
  }

}
