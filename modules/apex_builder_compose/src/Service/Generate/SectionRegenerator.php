<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;

/**
 * Regenerates one section's copy via the AI gateway.
 */
final class SectionRegenerator implements SectionRegeneratorInterface {

  /**
   * Constructs a SectionRegenerator.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The provider-agnostic AI gateway (JSON mode).
   * @param \Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface $registry
   *   Supplies the bundle's fillable fields for the prompt.
   * @param \Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface $validator
   *   Re-validates the regenerated fields (the trust boundary).
   */
  public function __construct(
    private readonly AiGatewayInterface $gateway,
    private readonly BundleSchemaRegistryInterface $registry,
    private readonly SpecValidatorInterface $validator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function regenerate(string $brief, string $bundle): array {
    $schema = $this->registry->getSchema($bundle);
    if ($schema === NULL) {
      return [];
    }

    $fields = [];
    foreach ($schema->fields as $field) {
      if ($field->role === FieldRole::Text || $field->role === FieldRole::Link) {
        $fields[] = $field->name . ' (' . $field->label . ')';
      }
    }
    if ($fields === []) {
      return [];
    }

    $list = implode(', ', $fields);
    $system = <<<PROMPT
    You are APEX Compose. Rewrite one section of a landing page, keeping it
    on-brief but with fresh wording. Write copy for the "{$schema->label}"
    section only, for these fields: {$list}.

    Return a single JSON object: { "fields": { "<field name>": "<copy>" } }.
    Use only the field names listed above. Write real, specific copy — never
    placeholders.
    PROMPT;

    $raw = $this->gateway->completeJson($system, $brief);
    $aiFields = (isset($raw['fields']) && is_array($raw['fields'])) ? $raw['fields'] : $raw;

    // Re-validate through the trust boundary so only clean, fillable fields
    // survive.
    $spec = $this->validator->validate([
      'sections' => [['bundle' => $bundle, 'fields' => $aiFields]],
    ]);

    return $spec->sections[0]->fields ?? [];
  }

}
