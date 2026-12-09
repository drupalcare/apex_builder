<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\AssistPrompt;
use Drupal\apex_builder_assist\Model\AssistRequest;

/**
 * Builds field-aware system/user prompts for an AI Assist request.
 */
interface AssistPromptBuilderInterface {

  /**
   * Builds the prompt for a request against a content type's profile.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistProfile $profile
   *   The content type's assist profile.
   * @param \Drupal\apex_builder_assist\Model\AssistRequest $request
   *   The assist request (field, operation, title, current value, hint,
   *   context).
   *
   * @return \Drupal\apex_builder_assist\Model\AssistPrompt
   *   The system + user prompt pair.
   */
  public function build(
    AssistProfile $profile,
    AssistRequest $request,
  ): AssistPrompt;

}
