<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai\Unit\Service\Gateway;

use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;
use Drupal\apex_builder_ai\Service\Gateway\ProviderSelector;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests provider selection and fallback.
 */
#[Group('apex_builder_ai')]
#[CoversClass(ProviderSelector::class)]
final class ProviderSelectorTest extends TestCase {

  /**
   * Builds a selector with mocked providers and a configured preference.
   *
   * @param string $preference
   *   The apex_ai_gateway.settings:ai_provider value.
   * @param bool $claudeAvailable
   *   Whether the Claude provider reports available.
   * @param bool $openAiAvailable
   *   Whether the OpenAI provider reports available.
   *
   * @return array{0: \Drupal\apex_builder_ai\Service\Gateway\ProviderSelector, 1: \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface, 2: \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface}
   *   The selector and the two provider mocks (claude, openai).
   */
  private function buildSelector(
    string $preference,
    bool $claudeAvailable,
    bool $openAiAvailable,
  ): array {
    $claude = $this->createMock(AiProviderInterface::class);
    $claude->method('isAvailable')->willReturn($claudeAvailable);
    $openai = $this->createMock(AiProviderInterface::class);
    $openai->method('isAvailable')->willReturn($openAiAvailable);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('ai_provider')->willReturn($preference);
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->with('apex_ai_gateway.settings')->willReturn($config);

    return [new ProviderSelector($claude, $openai, $factory), $claude, $openai];
  }

  /**
   * The configured provider is returned when it is available.
   */
  public function testPreferredProviderSelected(): void {
    [$selector, $claude] = $this->buildSelector('claude', TRUE, FALSE);
    $this->assertSame($claude, $selector->select());

    [$selector, , $openai] = $this->buildSelector('openai', FALSE, TRUE);
    $this->assertSame($openai, $selector->select());
  }

  /**
   * An unknown preference defaults to Claude.
   */
  public function testUnknownPreferenceDefaultsToClaude(): void {
    [$selector, $claude] = $this->buildSelector('', TRUE, TRUE);
    $this->assertSame($claude, $selector->select());
  }

  /**
   * Selection falls back to the other provider when the preferred has no key.
   */
  public function testFallbackWhenPreferredUnavailable(): void {
    [$selector, , $openai] = $this->buildSelector('claude', FALSE, TRUE);
    $this->assertSame($openai, $selector->select());
  }

  /**
   * Selection is NULL and unavailable when neither provider has a key.
   */
  public function testNoProviderAvailable(): void {
    [$selector] = $this->buildSelector('claude', FALSE, FALSE);
    $this->assertNull($selector->select());
    $this->assertFalse($selector->isAvailable());
  }

  /**
   * IsAvailable() is TRUE when a provider can be selected.
   */
  public function testIsAvailableWhenProviderSelectable(): void {
    [$selector] = $this->buildSelector('claude', TRUE, FALSE);
    $this->assertTrue($selector->isAvailable());
  }

}
