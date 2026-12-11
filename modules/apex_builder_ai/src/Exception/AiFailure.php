<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai\Exception;

/**
 * A category of AI request failure, each with a safe, actionable message.
 *
 * The apex_ai_gateway provider layer only documents `@throws
 * \RuntimeException`, so the
 * gateway classifies the raw provider error by inspecting its message and maps
 * it to one of these cases. The editor sees userMessage(); the raw detail is
 * logged, never shown — a provider error can carry an endpoint URL or response
 * body we must not surface in the UI.
 */
enum AiFailure {

  // No provider is configured, or its API key is missing.
  case NotConfigured;

  // The provider rejected the credentials (401 / 403 / invalid key).
  case Authentication;

  // The provider is rate-limited or out of quota (429 / insufficient quota).
  case QuotaExceeded;

  // This user has hit APEX Builder's own per-user request cap (flood control).
  case RateLimited;

  // The provider could not be reached (timeout, DNS, connection refused).
  case Network;

  // The provider replied, but not with usable content (unparseable JSON).
  case BadResponse;

  // Anything the classifier could not place.
  case Unknown;

  /**
   * A safe, actionable message for display in the editor UI.
   *
   * @return string
   *   A translated message that never contains provider-supplied detail.
   */
  public function userMessage(): string {
    return (string) match ($this) {
      self::NotConfigured => t('AI is not set up yet. Ask a site administrator to add an AI provider and API key in the AI settings.'),
      self::Authentication => t('The AI provider rejected the request — its API key looks missing or invalid. Check the key in the AI settings.'),
      self::QuotaExceeded => t('The AI provider is busy or out of quota. Wait a moment and try again.'),
      self::RateLimited => t('You have reached the AI usage limit for now. Wait a few minutes and try again.'),
      self::Network => t('Could not reach the AI provider. Check the connection and try again.'),
      self::BadResponse => t('The AI returned an unusable response. Try again, and simplify the brief if it keeps happening.'),
      self::Unknown => t('The AI request failed unexpectedly. Try again in a moment.'),
    };
  }

}
