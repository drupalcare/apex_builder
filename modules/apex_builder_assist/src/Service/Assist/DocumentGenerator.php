<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\DocumentRequest;

/**
 * Drafts a whole content type in one JSON call, then maps and trims fields.
 *
 * Generating all fields together (rather than one call per field) is both
 * faster and more coherent — the model writes the summary, body, and any
 * structured fields as one consistent piece.
 */
final class DocumentGenerator implements DocumentGeneratorInterface {

  /**
   * The system prompt that sets the writer's behavior.
   */
  private const SYSTEM_PROMPT = 'You are a professional web content writer for '
    . 'a site built with the APEX design system. Write clear, engaging, '
    . 'on-brand copy. Each JSON value must be plain field text — no labels, '
    . 'surrounding quotation marks, or markdown.';

  /**
   * Constructs a DocumentGenerator.
   *
   * @param \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface $profileProvider
   *   Provides the content type's field-aware profile.
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The provider-agnostic AI gateway.
   * @param \Drupal\apex_builder_assist\Service\Assist\SentenceTrimmerInterface $trimmer
   *   Trims hard-capped fields to fit.
   */
  public function __construct(
    private readonly AssistProfileProviderInterface $profileProvider,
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
  public function generate(DocumentRequest $request): array {
    $profile = $this->profileProvider->getProfile($request->bundle);
    if ($profile === NULL) {
      throw new \InvalidArgumentException(sprintf(
        'Content type "%s" is not AI-assistable.',
        $request->bundle,
      ));
    }

    $fields = array_values(array_diff(
      $profile->assistableFields(),
      $request->excludedFields,
    ));
    if ($request->generateTitle) {
      array_unshift($fields, 'title');
    }
    if ($fields === []) {
      return [];
    }
    $json = $this->gateway->completeJson(
      self::SYSTEM_PROMPT,
      $this->buildPrompt($profile, $request, $fields),
    );

    $result = [];
    foreach ($fields as $field) {
      $value = $json[$field] ?? NULL;
      if (!is_string($value) || trim($value) === '') {
        continue;
      }
      $value = trim($value);
      $maxChars = $request->fieldConstraints[$field]['maxChars'] ?? 0;
      if ($maxChars > 0) {
        $value = $this->trimmer->trim($value, $maxChars);
      }
      $result[$field] = $value;
    }

    return $result;
  }

  /**
   * Builds the JSON-document user prompt.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistProfile $profile
   *   The content type profile.
   * @param \Drupal\apex_builder_assist\Model\DocumentRequest $request
   *   The document request.
   * @param list<string> $fields
   *   The assistable field machine names.
   *
   * @return string
   *   The user prompt.
   */
  private function buildPrompt(
    AssistProfile $profile,
    DocumentRequest $request,
    array $fields,
  ): string {
    $lines = [];
    foreach ($fields as $field) {
      $role = $field === 'title'
        ? 'a concise, compelling title (under 12 words)'
        : ($profile->fieldRole($field) ?? 'content');
      $constraint = $this->constraintText($request->fieldConstraints[$field] ?? []);
      $lines[] = sprintf('- "%s": %s%s', $field, $role, $constraint);
    }

    $user = sprintf('Write the content for %s', $profile->label);
    if ($request->title !== '') {
      $user .= sprintf(' titled "%s"', $request->title);
    }
    $user .= ".\n";
    if ($request->brief !== '') {
      $user .= 'Brief: ' . $request->brief . "\n";
    }
    if ($request->tone !== '') {
      $user .= 'Tone: ' . $request->tone . ".\n";
    }

    return $user
      . "\nReturn a JSON object with exactly these keys, each a string value:\n"
      . implode("\n", $lines);
  }

  /**
   * Renders a per-field length constraint as a parenthetical hint.
   *
   * @param array{minWords?: int, maxWords?: int, maxChars?: int} $constraint
   *   The field's constraint.
   *
   * @return string
   *   A leading-space hint like " (roughly 600 to 1200 words)", or ''.
   */
  private function constraintText(array $constraint): string {
    if (($constraint['maxChars'] ?? 0) > 0) {
      return sprintf(' (under about %d characters)', $constraint['maxChars']);
    }
    if (($constraint['minWords'] ?? 0) > 0 && ($constraint['maxWords'] ?? 0) > 0) {
      return sprintf(
        ' (roughly %d to %d words)',
        $constraint['minWords'],
        $constraint['maxWords'],
      );
    }
    if (($constraint['minWords'] ?? 0) > 0) {
      return sprintf(' (at least %d words)', $constraint['minWords']);
    }

    return '';
  }

}
