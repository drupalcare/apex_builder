<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Hook;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Runtime status reporting for the APEX Builder AI foundation.
 *
 * Surfaces on the status report whether the AI gateway can actually reach a
 * provider, so an administrator learns why AI features are unavailable before
 * an editor hits a dead assist button.
 */
final class ApexBuilderAiHooks {

  use StringTranslationTrait;

  /**
   * Constructs an ApexBuilderAiHooks.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The AI gateway, used to check provider availability.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler, used to detect the Key module.
   */
  public function __construct(
    private readonly AiGatewayInterface $gateway,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Reports whether APEX Builder AI can reach a configured provider.
   *
   * @return array<string, array<string, mixed>>
   *   Requirements keyed by machine name, per hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    if ($this->gateway->isAvailable()) {
      return [
        'apex_builder_ai' => [
          'title' => $this->t('APEX Builder AI'),
          'value' => $this->t('Ready'),
          'severity' => RequirementSeverity::OK,
        ],
      ];
    }

    // The link is built here and passed as a placeholder so no markup sits in
    // a translatable string (markup there renders trusted, making 'translate
    // interface' a stored-XSS vector). `@` does not double-escape it:
    // FormattableMarkup::placeholderEscape() returns `(string) $value` for a
    // MarkupInterface (FormattableMarkup.php:237-239) and Link::toString()
    // returns a GeneratedLink (Link.php:164-166).
    $settings = Link::fromTextAndUrl(
      $this->t('APEX AI settings'),
      Url::fromRoute('apex_ai_gateway.settings'),
    )->toString();

    $description = $this->moduleHandler->moduleExists('key')
      ? $this->t('APEX Builder AI features are turned off until an API key is added and a provider is chosen on the @settings page.', [
        '@settings' => $settings,
      ])
      : $this->t('APEX Builder AI features need the Key module to store API keys. Install and enable Key, then add a key on the @settings page.', [
        '@settings' => $settings,
      ]);

    return [
      'apex_builder_ai' => [
        'title' => $this->t('APEX Builder AI'),
        'value' => $this->t('Not configured'),
        'severity' => RequirementSeverity::Warning,
        'description' => $description,
      ],
    ];
  }

}
