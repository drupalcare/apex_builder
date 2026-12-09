<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Model;

/**
 * Describes what a content type's fields mean, so prompts are field-aware.
 *
 * This is the product's moat in data form: apex_builder knows that a person's
 * body field is a biography and a case study's results field is measurable
 * outcomes, so the AI writes the right thing in the right place.
 */
final class AssistProfile {

  /**
   * Constructs an AssistProfile.
   *
   * @param string $bundle
   *   The node bundle machine name (e.g. 'apex_person').
   * @param string $label
   *   A human phrase naming the content type (e.g. 'a team member profile').
   * @param array<string, string> $fields
   *   Assistable field machine name => human role description of that field.
   * @param string|null $bodyField
   *   The primary long-form field the body-length control governs, or NULL
   *   when the content type has no long-form field.
   */
  public function __construct(
    public readonly string $bundle,
    public readonly string $label,
    public readonly array $fields,
    public readonly ?string $bodyField = NULL,
  ) {}

  /**
   * Whether the given field is AI-assistable on this content type.
   *
   * @param string $field
   *   The field machine name.
   *
   * @return bool
   *   TRUE when the field has an assist profile.
   */
  public function isAssistable(string $field): bool {
    return isset($this->fields[$field]);
  }

  /**
   * The human role description for a field.
   *
   * @param string $field
   *   The field machine name.
   *
   * @return string|null
   *   The role description, or NULL when the field is not assistable.
   */
  public function fieldRole(string $field): ?string {
    return $this->fields[$field] ?? NULL;
  }

  /**
   * The machine names of every assistable field.
   *
   * @return list<string>
   *   The assistable field machine names.
   */
  public function assistableFields(): array {
    return array_keys($this->fields);
  }

}
