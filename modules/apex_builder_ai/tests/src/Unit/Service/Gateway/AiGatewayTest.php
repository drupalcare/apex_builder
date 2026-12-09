<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai\Unit\Service\Gateway;

use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;
use Drupal\apex_builder_ai\Exception\AiFailure;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\apex_builder_ai\Service\Gateway\AiGateway;
use Drupal\apex_builder_ai\Service\Gateway\JsonResponseParserInterface;
use Drupal\apex_builder_ai\Service\Gateway\ProviderSelectorInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the AI gateway: completion, availability, and JSON retry.
 */
#[Group('apex_builder_ai')]
#[CoversClass(AiGateway::class)]
final class AiGatewayTest extends TestCase {

  /**
   * The provider selector mock.
   *
   * @var \Drupal\apex_builder_ai\Service\Gateway\ProviderSelectorInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private ProviderSelectorInterface $selector;

  /**
   * The JSON parser mock.
   *
   * @var \Drupal\apex_builder_ai\Service\Gateway\JsonResponseParserInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private JsonResponseParserInterface $parser;

  /**
   * The logger mock.
   *
   * @var \Psr\Log\LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private LoggerInterface $logger;

  /**
   * The flood-control mock.
   *
   * @var \Drupal\Core\Flood\FloodInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private FloodInterface $flood;

  /**
   * The current-user mock.
   *
   * @var \Drupal\Core\Session\AccountInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private AccountInterface $currentUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->selector = $this->createMock(ProviderSelectorInterface::class);
    $this->parser = $this->createMock(JsonResponseParserInterface::class);
    $this->logger = $this->createMock(LoggerInterface::class);
    $this->flood = $this->createMock(FloodInterface::class);
    // Allow calls by default; the rate-limit test overrides this.
    $this->flood->method('isAllowed')->willReturn(TRUE);
    $this->currentUser = $this->createMock(AccountInterface::class);
    $this->currentUser->method('id')->willReturn(7);
  }

  /**
   * Builds the gateway under test.
   *
   * @return \Drupal\apex_builder_ai\Service\Gateway\AiGateway
   *   The gateway wired to the mocks.
   */
  private function gateway(): AiGateway {
    return new AiGateway(
      $this->selector,
      $this->parser,
      $this->logger,
      $this->flood,
      $this->currentUser,
    );
  }

  /**
   * Builds a provider mock whose call() returns the given text.
   *
   * @param string $response
   *   The text the provider returns from call().
   * @param int $calls
   *   The exact number of expected call() invocations.
   *
   * @return \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface
   *   The configured provider mock.
   */
  private function provider(string $response, int $calls): AiProviderInterface {
    $provider = $this->createMock(AiProviderInterface::class);
    $provider->expects($this->exactly($calls))
      ->method('call')
      ->willReturn($response);
    return $provider;
  }

  /**
   * IsAvailable() delegates to the provider selector.
   */
  public function testIsAvailableDelegates(): void {
    $this->selector->method('isAvailable')->willReturn(TRUE);
    $this->assertTrue($this->gateway()->isAvailable());
  }

  /**
   * Complete() throws when no provider is available.
   */
  public function testCompleteThrowsWithoutProvider(): void {
    $this->selector->method('select')->willReturn(NULL);
    $this->expectException(\RuntimeException::class);
    $this->gateway()->complete('system', 'user');
  }

  /**
   * The rate limit is applied with a real ceiling, not merely respected.
   *
   * `testCompleteThrowsWhenRateLimited` mocks `isAllowed()` to return FALSE,
   * so it proves only that the gateway obeys the flood service; raising
   * `MAX_CALLS_PER_WINDOW` to 999999 would fail no test. This pins the
   * arguments that reach core: a threshold that is a real bound and a real
   * window, keyed per user.
   */
  public function testRateLimitPassesRealCeilingToFlood(): void {
    $seen = [];
    $this->flood = $this->createMock(FloodInterface::class);
    $this->flood->method('isAllowed')
      ->willReturnCallback(
        function (string $event, int $threshold, int $window, ?string $id) use (&$seen): bool {
          $seen = [
            'event' => $event,
            'threshold' => $threshold,
            'window' => $window,
            'identifier' => $id,
          ];

          return TRUE;
        },
      );
    $this->selector->method('select')->willReturn($this->provider('ok', 1));

    $this->gateway()->complete('system', 'user');

    $this->assertNotSame([], $seen, 'isAllowed() was never called, so the '
      . 'gateway is not rate limited at all.');
    $this->assertSame('apex_builder_ai.request', $seen['event']);
    $this->assertIsInt($seen['threshold']);
    $this->assertGreaterThan(0, $seen['threshold'], 'A threshold of zero or '
      . 'less is not a ceiling.');
    $this->assertLessThanOrEqual(
      500,
      $seen['threshold'],
      'The per-window call ceiling has grown past 500. That is no longer a '
      . 'bound on cost or abuse -- it is an unlimited gateway with a large '
      . 'number in front of it. Raise this bound deliberately, in a commit '
      . 'that says why, or leave the ceiling where it is.',
    );
    $this->assertGreaterThanOrEqual(
      60,
      $seen['window'],
      'A window shorter than a minute makes the ceiling meaningless: the '
      . 'bucket empties faster than a caller can be slowed down.',
    );
    $this->assertIsString($seen['identifier']);
    $this->assertStringStartsWith(
      'user:',
      $seen['identifier'],
      'The flood identifier is no longer per-user, so every caller shares one '
      . 'bucket -- one heavy user would lock out everyone else.',
    );
  }

  /**
   * Complete() throws RateLimited when the per-user flood cap is exhausted.
   */
  public function testCompleteThrowsWhenRateLimited(): void {
    $this->flood = $this->createMock(FloodInterface::class);
    $this->flood->method('isAllowed')->willReturn(FALSE);
    // The provider must never be reached once the cap is hit.
    $this->selector->expects($this->never())->method('select');

    try {
      $this->gateway()->complete('system', 'user');
      $this->fail('Expected an AiGatewayException.');
    }
    catch (AiGatewayException $e) {
      $this->assertSame(AiFailure::RateLimited, $e->category);
    }
  }

  /**
   * Complete() returns the provider's response text.
   */
  public function testCompleteReturnsProviderResponse(): void {
    $this->selector->method('select')
      ->willReturn($this->provider('hello', 1));
    $this->assertSame('hello', $this->gateway()->complete('system', 'user'));
  }

  /**
   * CompleteJson() returns the parsed object on the first attempt.
   */
  public function testCompleteJsonSucceedsFirstTry(): void {
    $this->selector->method('select')
      ->willReturn($this->provider('{"ok":true}', 1));
    $this->parser->method('parse')->willReturn(['ok' => TRUE]);
    $this->logger->expects($this->never())->method('warning');

    $this->assertSame(['ok' => TRUE], $this->gateway()->completeJson('s', 'u'));
  }

  /**
   * CompleteJson() retries once, logs, and returns the parsed object.
   */
  public function testCompleteJsonRetriesThenSucceeds(): void {
    $this->selector->method('select')
      ->willReturn($this->provider('noise', 2));
    $this->parser->method('parse')
      ->willReturnOnConsecutiveCalls(NULL, ['ok' => TRUE]);
    $this->logger->expects($this->once())->method('warning');

    $this->assertSame(['ok' => TRUE], $this->gateway()->completeJson('s', 'u'));
  }

  /**
   * The corrective retry actually carries the corrective instruction.
   *
   * `testCompleteJsonRetriesThenSucceeds` does not assert that the second call
   * differs from the first; without the instruction the retry is a second
   * billed call of the same prompt.
   */
  public function testTheRetryCarriesTheCorrectiveInstruction(): void {
    $prompts = [];
    $provider = $this->createMock(AiProviderInterface::class);
    $provider->method('call')
      ->willReturnCallback(
        function (string $system, string $user) use (&$prompts): string {
          $prompts[] = $user;

          return 'noise';
        },
      );
    $this->selector->method('select')->willReturn($provider);
    $this->parser->method('parse')
      ->willReturnOnConsecutiveCalls(NULL, ['ok' => TRUE]);

    $this->gateway()->completeJson('system', 'the original ask');

    $this->assertCount(2, $prompts, 'Expected exactly one corrective retry.');
    $this->assertSame('the original ask', $prompts[0]);
    $this->assertNotSame(
      $prompts[0],
      $prompts[1],
      'The retry sent the identical prompt, so it is a repeat rather than a '
      . 'correction -- same provider cost, no added chance of success.',
    );
    $this->assertStringContainsString(
      'JSON',
      $prompts[1],
      'The retry prompt no longer mentions JSON, which is the one thing the '
      . 'corrective instruction exists to say.',
    );
  }

  /**
   * CompleteJson() throws when JSON is still invalid after the retry.
   */
  public function testCompleteJsonThrowsAfterFailedRetry(): void {
    $this->selector->method('select')
      ->willReturn($this->provider('noise', 2));
    $this->parser->method('parse')->willReturn(NULL);

    $this->expectException(\RuntimeException::class);
    $this->gateway()->completeJson('s', 'u');
  }

}
