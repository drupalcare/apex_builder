<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai\Unit\Exception;

use Drupal\apex_builder_ai\Exception\AiFailure;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the provider-error classifier and the wrapping factory.
 */
#[Group('apex_builder_ai')]
#[CoversClass(AiGatewayException::class)]
final class AiGatewayExceptionTest extends TestCase {

  /**
   * Classify() maps a raw provider message to the right failure category.
   */
  #[DataProvider('messageProvider')]
  public function testClassify(string $message, AiFailure $expected): void {
    $this->assertSame($expected, AiGatewayException::classify($message));
  }

  /**
   * Provides raw provider messages and their expected categories.
   *
   * @return array<string, array{string, \Drupal\apex_builder_ai\Exception\AiFailure}>
   *   Test cases keyed by description.
   */
  public static function messageProvider(): array {
    return [
      'rate limit 429' => [
        'OpenAI API request failed: Client error: `POST https://api.openai.com/v1/chat/completions` resulted in a `429 Too Many Requests` response',
        AiFailure::QuotaExceeded,
      ],
      'insufficient quota' => [
        // The provider's own error text, quoted exactly.
        // cspell:disable-next-line
        'You exceeded your current quota, please check your plan.',
        AiFailure::QuotaExceeded,
      ],
      'unauthorized 401' => [
        'Claude API request failed: `401 Unauthorized`',
        AiFailure::Authentication,
      ],
      'invalid api key' => [
        'Error: invalid_api_key provided.',
        AiFailure::Authentication,
      ],
      'no key configured' => [
        'No OpenAI API key available.',
        AiFailure::Authentication,
      ],
      'connection timeout' => [
        'cURL error 28: Operation timed out after 30000 milliseconds',
        AiFailure::Network,
      ],
      'dns failure' => [
        'cURL error 6: Could not resolve host: api.openai.com',
        AiFailure::Network,
      ],
      'no provider' => [
        'No AI provider is configured or available.',
        AiFailure::NotConfigured,
      ],
      'unrecognized' => [
        'Something entirely unexpected happened.',
        AiFailure::Unknown,
      ],
    ];
  }

  /**
   * FromProviderError() classifies and preserves the original as previous.
   */
  public function testFromProviderErrorWrapsPrevious(): void {
    $previous = new \RuntimeException('429 Too Many Requests');
    $exception = AiGatewayException::fromProviderError($previous);

    $this->assertSame(AiFailure::QuotaExceeded, $exception->category);
    $this->assertSame($previous, $exception->getPrevious());
    $this->assertSame('429 Too Many Requests', $exception->getMessage());
  }

  /**
   * The exception is a \RuntimeException, honoring existing catch contracts.
   */
  public function testIsRuntimeException(): void {
    $exception = new AiGatewayException(AiFailure::Unknown, 'boom');
    $this->assertInstanceOf(\RuntimeException::class, $exception);
  }

}
