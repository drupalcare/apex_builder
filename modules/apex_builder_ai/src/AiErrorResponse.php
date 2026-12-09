<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai;

use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\MessageCommand;

/**
 * Turns a failed AI request into a safe editor message plus a full log entry.
 *
 * Single source of truth for how APEX Builder AI panels report a failure: the
 * user sees a clean, categorized, actionable message; the raw provider detail
 * (which may carry an endpoint URL or response body) goes only to the log.
 * Both the Compose and Assist Ajax handlers call this instead of echoing an
 * exception message to the browser.
 */
final class AiErrorResponse {

  /**
   * Adds an error message command for a failed AI request and logs the detail.
   *
   * @param \Drupal\Core\Ajax\AjaxResponse $response
   *   The Ajax response to add the message command to.
   * @param \Throwable $error
   *   The caught error. An AiGatewayException yields a categorized message;
   *   anything else yields a generic one.
   * @param string $channel
   *   The logger channel name (e.g. 'apex_builder_assist').
   */
  public static function apply(
    AjaxResponse $response,
    \Throwable $error,
    string $channel,
  ): void {
    if ($error instanceof AiGatewayException) {
      $userMessage = $error->category->userMessage();
      $category = $error->category->name;
      $detail = $error->getPrevious()?->getMessage() ?? $error->getMessage();
    }
    else {
      $userMessage = (string) t('The AI request failed unexpectedly. Try again in a moment.');
      $category = 'Unexpected';
      $detail = $error->getMessage();
    }

    $response->addCommand(
      new MessageCommand($userMessage, NULL, ['type' => 'error']),
    );
    \Drupal::logger($channel)->error('AI request failed [@category]: @detail', [
      '@category' => $category,
      '@detail' => $detail,
    ]);
  }

}
