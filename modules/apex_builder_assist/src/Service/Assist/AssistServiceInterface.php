<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\Model\AssistRequest;

/**
 * Runs one AI Assist action end to end and returns the generated text.
 */
interface AssistServiceInterface {

  /**
   * Whether AI Assist can run (a provider is configured and available).
   *
   * @return bool
   *   TRUE when the AI gateway is available.
   */
  public function isAvailable(): bool;

  /**
   * Generates or improves field text for a request.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistRequest $request
   *   The assist request.
   *
   * @return string
   *   The generated field text, trimmed.
   *
   * @throws \InvalidArgumentException
   *   When the field is not assistable, or Improve is requested with no
   *   existing text.
   * @throws \RuntimeException
   *   When no AI provider is available or the model call fails.
   */
  public function assist(AssistRequest $request): string;

}
