<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_assist\Model\AssistRequest;

/**
 * Orchestrates a single AI Assist action: profile, prompt, gateway.
 */
final class AssistService implements AssistServiceInterface {

  /**
   * Constructs an AssistService.
   *
   * @param \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface $profileProvider
   *   Provides the content type's field-aware profile.
   * @param \Drupal\apex_builder_assist\Service\Assist\AssistPromptBuilderInterface $promptBuilder
   *   Builds the system/user prompt from the profile and request.
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The provider-agnostic AI gateway.
   * @param \Drupal\apex_builder_assist\Service\Assist\SentenceTrimmerInterface $trimmer
   *   Trims output to a hard character cap when the field has one.
   */
  public function __construct(
    private readonly AssistProfileProviderInterface $profileProvider,
    private readonly AssistPromptBuilderInterface $promptBuilder,
    private readonly AiGatewayInterface $gateway,
    private readonly SentenceTrimmerInterface $trimmer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->gateway->isAvailable();
  }

  /**
   * {@inheritdoc}
   */
  public function assist(AssistRequest $request): string {
    $profile = $this->profileProvider->getProfile($request->bundle);
    if ($profile === NULL || !$profile->isAssistable($request->field)) {
      throw new \InvalidArgumentException(sprintf(
        'Field "%s" on content type "%s" is not AI-assistable.',
        $request->field,
        $request->bundle,
      ));
    }

    if (
      $request->operation === AssistOperation::Improve
      && trim($request->currentValue) === ''
    ) {
      throw new \InvalidArgumentException(
        'The Improve operation needs existing text to rewrite.'
      );
    }

    $prompt = $this->promptBuilder->build($profile, $request);
    $text = trim($this->gateway->complete($prompt->system, $prompt->user));

    // Fields with a hard character cap must fit; a model can overshoot.
    if ($request->maxChars > 0) {
      $text = $this->trimmer->trim($text, $request->maxChars);
    }

    return $text;
  }

}
