<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Exception;

/**
 * A classified AI request failure.
 *
 * Wraps the raw provider/gateway error so callers can show a safe message
 * (via $category->userMessage()) while logging getPrevious() for diagnosis.
 * Extends \RuntimeException so existing `@throws \RuntimeException` contracts
 * and catch blocks keep working.
 */
final class AiGatewayException extends \RuntimeException {

  /**
   * Constructs an AiGatewayException.
   *
   * @param \Drupal\apex_builder_ai\Exception\AiFailure $category
   *   The failure category, which selects the user-facing message.
   * @param string $message
   *   The technical message, for logging only — never shown to the user.
   * @param \Throwable|null $previous
   *   The original error, if this wraps one.
   */
  public function __construct(
    public readonly AiFailure $category,
    string $message,
    ?\Throwable $previous = NULL,
  ) {
    parent::__construct($message, 0, $previous);
  }

  /**
   * Builds an exception from a raw provider error, classifying its message.
   *
   * @param \Throwable $previous
   *   The provider error thrown by apex_ai_gateway (a \RuntimeException in
   *   practice).
   *
   * @return self
   *   The classified, wrapping exception.
   */
  public static function fromProviderError(\Throwable $previous): self {
    return new self(
      self::classify($previous->getMessage()),
      $previous->getMessage(),
      $previous,
    );
  }

  /**
   * Classifies a provider error message into a failure category.
   *
   * The apex_ai_gateway providers throw \RuntimeException with the Guzzle
   * message
   * embedded, so HTTP status codes and provider error strings are the only
   * cross-provider signal; they are matched by substring.
   *
   * @param string $message
   *   The raw error message.
   *
   * @return \Drupal\apex_builder_ai\Exception\AiFailure
   *   The matched category, or AiFailure::Unknown.
   */
  public static function classify(string $message): AiFailure {
    $text = strtolower($message);
    return match (TRUE) {
      str_contains($text, '429')
      || str_contains($text, 'too many requests')
      || str_contains($text, 'rate limit')
      || str_contains($text, 'quota')
        => AiFailure::QuotaExceeded,

      str_contains($text, '401')
      || str_contains($text, '403')
      || str_contains($text, 'unauthorized')
      || str_contains($text, 'invalid_api_key')
      || str_contains($text, 'authentication')
      || str_contains($text, 'no openai api key')
      || str_contains($text, 'no claude api key')
        => AiFailure::Authentication,

      str_contains($text, 'timed out')
      || str_contains($text, 'timeout')
      || str_contains($text, 'could not resolve')
      || str_contains($text, 'connection refused')
      || str_contains($text, 'failed to connect')
      || str_contains($text, 'curl')
        => AiFailure::Network,

      str_contains($text, 'no ai provider')
        => AiFailure::NotConfigured,

      default => AiFailure::Unknown,
    };
  }

}
