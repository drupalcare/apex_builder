<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\apex_builder_ai\Exception\AiFailure;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\apex_builder_ai\Service\Gateway\AiGateway;
use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_ai_bridge\Service\Gateway\DrupalAiBuilderGateway;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The three states again, on the seam Compose and Assist actually use.
 *
 * The same three states as apex_ai_bridge's test, on a gateway that returns a
 * raw string plus exceptions rather than `AiGatewayResult`, so no shared base.
 * Decorating only `apex_ai_gateway.gateway` would leave this seam untouched,
 * because `apex_builder_ai.services.yml:12-13` reaches into
 * `@apex_ai_gateway.provider.claude` / `.openai` directly.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class ApexBuilderAiBridgeStatesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'taxonomy',
    'text',
    'image',
    'file',
    'datetime',
    'options',
    'path',
    'path_alias',
    'entity_reference_revisions',
    'paragraphs',
    'field_group',
    'apex',
    'apex_ai_gateway',
    'apex_builder',
    'apex_builder_ai',
    'key',
    'ai',
    'apex_builder_ai_bridge',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['ai']);
  }

  /**
   * STATE 2/3 wiring — the decorator wraps apex_builder_ai's own gateway.
   */
  public function testTheDecoratorWrapsRatherThanReplaces(): void {
    $gateway = $this->container->get('apex_builder_ai.gateway');

    self::assertInstanceOf(DrupalAiBuilderGateway::class, $gateway);
    self::assertInstanceOf(AiGateway::class, $this->innerOf($gateway));
  }

  /**
   * The interface alias follows the decorator, so all five consumers do too.
   *
   * The alias at apex_builder_ai.services.yml:31 points the interface at the
   * gateway id; Compose (:57, :73) and Assist (:21, :29, :52) inject that id.
   */
  public function testTheInterfaceAliasFollowsTheDecorator(): void {
    self::assertInstanceOf(
      DrupalAiBuilderGateway::class,
      $this->container->get(AiGatewayInterface::class),
    );
  }

  /**
   * STATE 2a — no drupal/ai provider: complete() reaches apex_builder_ai.
   *
   * The inner gateway throws NotConfigured because apex_ai_gateway holds no
   * key. That
   * specific category is the evidence: the bridge's own failures are
   * BadResponse or RateLimited, never NotConfigured.
   */
  public function testStateTwoWithNoProvidersDelegatesToApexBuilderAi(): void {
    self::assertFalse(
      $this->container->get('ai.provider')
        ->hasProvidersForOperationType('chat', TRUE),
      'Precondition: drupal/ai has no usable chat provider.',
    );

    try {
      $this->container->get('apex_builder_ai.gateway')
        ->complete('system', 'user');
      self::fail('Expected AiGatewayException.');
    }
    catch (AiGatewayException $e) {
      self::assertSame(
        AiFailure::NotConfigured,
        $e->category,
        'apex_builder_ai answered: NotConfigured is its category, not ours.',
      );
    }
  }

  /**
   * STATE 2b — a provider exists but no default is configured: still inner.
   */
  public function testStateTwoWithProviderButNoDefaultDelegates(): void {
    $this->enableAiTest();

    self::assertTrue(
      $this->container->get('ai.provider')
        ->hasProvidersForOperationType('chat', TRUE),
    );
    self::assertNull(
      $this->container->get('ai.provider')
        ->getDefaultProviderForOperationType('chat'),
    );

    $this->expectException(AiGatewayException::class);
    $this->container->get('apex_builder_ai.gateway')
      ->complete('system', 'user');
  }

  /**
   * STATE 2 — isAvailable() is FALSE when neither transport can answer.
   */
  public function testStateTwoReportsUnavailable(): void {
    self::assertFalse(
      $this->container->get('apex_builder_ai.gateway')->isAvailable(),
    );
  }

  /**
   * STATE 3 — a configured drupal/ai provider answers complete().
   */
  public function testStateThreeRoutesCompleteThroughDrupalAi(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    $gateway = $this->container->get('apex_builder_ai.gateway');

    self::assertTrue($gateway->isAvailable());
    self::assertStringContainsString(
      'Ping from Compose',
      $gateway->complete('system', 'Ping from Compose'),
    );
  }

  /**
   * STATE 3 — completeJson() parses what drupal/ai returns.
   *
   * EchoProvider echoes the prompt, so a JSON prompt comes back as JSON and
   * the suite's own JsonResponseParser decodes it: the bridge uses the suite's
   * parser, not a second copy.
   */
  public function testStateThreeCompleteJsonUsesTheSuiteParser(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    $decoded = $this->container->get('apex_builder_ai.gateway')
      ->completeJson('system', '{"section":"hero","weight":1}');

    self::assertSame('hero', $decoded['section'] ?? NULL);
    self::assertSame(1, $decoded['weight'] ?? NULL);
  }

  /**
   * The per-user cap survives the switch to drupal/ai.
   *
   * The same flood event as apex_builder_ai means one budget across both
   * transports; blocking it must stop the bridge.
   */
  public function testTheSharedRateLimitStillApplies(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    $flood = $this->container->get('flood');
    $identifier = 'user:' . $this->container->get('current_user')->id();

    // Exhaust the shared window.
    for ($i = 0; $i < 61; $i++) {
      $flood->register('apex_builder_ai.request', 3600, $identifier);
    }

    try {
      $this->container->get('apex_builder_ai.gateway')
        ->complete('system', 'user');
      self::fail('Expected the shared cap to stop the call.');
    }
    catch (AiGatewayException $e) {
      self::assertSame(AiFailure::RateLimited, $e->category);
    }
  }

  /**
   * The APEX Builder transport stays usable while drupal/ai is active.
   */
  public function testApexBuilderAiStaysUsableWhileDrupalAiIsActive(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    self::assertInstanceOf(
      AiGateway::class,
      $this->innerOf($this->container->get('apex_builder_ai.gateway')),
    );

    $this->config('ai.settings')->set('default_providers', [])->save();

    $this->expectException(AiGatewayException::class);
    $this->container->get('apex_builder_ai.gateway')
      ->complete('system', 'user');
  }

  /**
   * The decorated gateway held inside a decorator.
   *
   * Reflection, because Symfony inlines a decorated service with one consumer
   * and `apex_builder_ai_bridge.gateway.inner` is not fetchable; making it
   * public would change production wiring.
   *
   * @param object $decorator
   *   The decorating service.
   *
   * @return object|null
   *   The decorated service, or NULL when absent.
   */
  private function innerOf(object $decorator): ?object {
    $value = (new \ReflectionProperty($decorator, 'inner'))
      ->getValue($decorator);

    return is_object($value) ? $value : NULL;
  }

  /**
   * Enables ai_test and installs the storage its EchoProvider reads.
   */
  private function enableAiTest(): void {
    $this->enableModules(['ai_test']);
    $this->installEntitySchema('ai_mock_provider_result');
  }

  /**
   * Points drupal/ai's chat operation at the ai_test EchoProvider.
   */
  private function configureEchoProvider(): void {
    $this->config('ai.settings')
      ->set('default_providers', [
        'chat' => [
          'provider_id' => 'echoai',
          'model_id' => 'gpt-test',
        ],
      ])
      ->save();
  }

}
