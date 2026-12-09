<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\AssistPrompt;
use Drupal\apex_builder_assist\Model\AssistRequest;

/**
 * Composes field-aware prompts from a profile and a request.
 *
 * Pure and deterministic: the same inputs always produce the same prompt, so
 * the prompt shape is fully unit-testable without calling a model.
 */
final class AssistPromptBuilder implements AssistPromptBuilderInterface {

  /**
   * The shared system prompt that sets the writer's behavior.
   */
  private const SYSTEM_PROMPT = 'You are a professional web content writer for '
    . 'a site built with the APEX design system. Write clear, engaging, '
    . 'on-brand copy. Return only the requested text — no preamble, labels, '
    . 'surrounding quotation marks, or markdown.';

  /**
   * {@inheritdoc}
   */
  public function build(
    AssistProfile $profile,
    AssistRequest $request,
  ): AssistPrompt {
    $role = $profile->fieldRole($request->field) ?? 'the field content';

    $user = match ($request->operation) {
      AssistOperation::Draft => $this->buildDraft($profile, $request, $role),
      AssistOperation::Improve => $this->buildImprove($profile, $request, $role),
    };

    return new AssistPrompt(self::SYSTEM_PROMPT, $user);
  }

  /**
   * Builds the user prompt for the Draft operation.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistProfile $profile
   *   The content type profile.
   * @param \Drupal\apex_builder_assist\Model\AssistRequest $request
   *   The assist request.
   * @param string $role
   *   The target field's role description.
   *
   * @return string
   *   The user prompt.
   */
  private function buildDraft(
    AssistProfile $profile,
    AssistRequest $request,
    string $role,
  ): string {
    $user = sprintf('Write %s for %s', $role, $profile->label);
    if ($request->title !== '') {
      $user .= sprintf(' titled "%s"', $request->title);
    }
    $user .= '.';

    if ($request->hint !== '') {
      $user .= ' Additional guidance: ' . $request->hint . '.';
    }
    $user .= $this->constraints($request);

    $context = $this->formatContext($request->context);
    if ($context !== '') {
      $user .= "\n\nUse this context:\n" . $context;
    }

    return $user;
  }

  /**
   * Builds the user prompt for the Improve operation.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistProfile $profile
   *   The content type profile.
   * @param \Drupal\apex_builder_assist\Model\AssistRequest $request
   *   The assist request.
   * @param string $role
   *   The target field's role description.
   *
   * @return string
   *   The user prompt.
   */
  private function buildImprove(
    AssistProfile $profile,
    AssistRequest $request,
    string $role,
  ): string {
    $user = sprintf(
      'Rewrite %s for %s to be clearer and more polished',
      $role,
      $profile->label,
    );
    if ($request->hint !== '') {
      $user .= ', and ' . $request->hint;
    }
    $user .= '.' . $this->constraints($request);

    return $user . "\n\nText to rewrite:\n" . $request->currentValue;
  }

  /**
   * Builds the tone and length instruction suffix for a request.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistRequest $request
   *   The assist request.
   *
   * @return string
   *   A leading-space-prefixed instruction string, or '' when none apply.
   */
  private function constraints(AssistRequest $request): string {
    $parts = [];
    if ($request->tone !== '') {
      $parts[] = sprintf('Write in a %s tone.', strtolower($request->tone));
    }
    if ($request->maxChars > 0) {
      $parts[] = sprintf('Keep it under about %d characters.', $request->maxChars);
    }
    elseif ($request->minWords > 0 && $request->maxWords > 0) {
      $parts[] = sprintf(
        'Aim for roughly %d to %d words.',
        $request->minWords,
        $request->maxWords,
      );
    }
    elseif ($request->minWords > 0) {
      $parts[] = sprintf('Aim for at least %d words.', $request->minWords);
    }

    return $parts === [] ? '' : ' ' . implode(' ', $parts);
  }

  /**
   * Formats sibling context values as a bullet list, skipping empties.
   *
   * @param array<string, string> $context
   *   Human label => value pairs.
   *
   * @return string
   *   A newline-separated bullet list, or the empty string when no context.
   */
  private function formatContext(array $context): string {
    $lines = [];
    foreach ($context as $label => $value) {
      $value = trim($value);
      if ($value !== '') {
        $lines[] = '- ' . $label . ': ' . $value;
      }
    }

    return implode("\n", $lines);
  }

}
