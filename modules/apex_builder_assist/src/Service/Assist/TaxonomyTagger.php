<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\FieldConfigInterface;
use Drupal\taxonomy\Entity\Term;

/**
 * Suggests taxonomy terms with the AI and resolves them without duplicates.
 */
final class TaxonomyTagger implements TaxonomyTaggerInterface {

  /**
   * Existing terms listed to the AI for a fixed vocabulary, at most.
   */
  private const MAX_EXISTING = 50;

  /**
   * Terms accepted per field, at most.
   */
  private const MAX_PER_FIELD = 8;

  /**
   * Constructs a TaxonomyTagger.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The provider-agnostic AI gateway (JSON mode).
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $fieldManager
   *   Finds the bundle's taxonomy fields.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads and creates taxonomy terms.
   */
  public function __construct(
    private readonly AiGatewayInterface $gateway,
    private readonly EntityFieldManagerInterface $fieldManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function tag(string $bundle, string $brief, array $exclude = []): array {
    $fields = $this->taxonomyFields($bundle);
    // Drop excluded fields before anything runs, so a skipped field is never
    // sent to the model and (for auto-create fields) never has a term created.
    foreach ($exclude as $name) {
      unset($fields[$name]);
    }
    if ($fields === []) {
      return [];
    }

    $suggested = $this->gateway->completeJson($this->prompt($fields), $brief);

    $result = [];
    foreach ($fields as $name => $info) {
      $proposed = $suggested[$name] ?? NULL;
      if (!is_array($proposed)) {
        continue;
      }
      $tids = [];
      foreach (array_slice($proposed, 0, self::MAX_PER_FIELD) as $termName) {
        $tid = is_string($termName)
          ? $this->resolve($info['vocab'], $termName, $info['auto'])
          : NULL;
        if ($tid !== NULL) {
          $tids[] = $tid;
        }
      }
      if ($tids !== []) {
        $result[$name] = array_values(array_unique($tids));
      }
    }

    return $result;
  }

  /**
   * The bundle's taxonomy reference fields with vocab + auto-create flag.
   *
   * @param string $bundle
   *   The node bundle machine name.
   *
   * @return array<string, array{label: string, vocab: string, auto: bool}>
   *   Field machine name => its vocabulary and whether it auto-creates.
   */
  private function taxonomyFields(string $bundle): array {
    $fields = [];
    // Field names are typed array keys; a domain guard would be dead code.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($this->fieldManager->getFieldDefinitions('node', $bundle) as $name => $definition) {
      if (!$definition instanceof FieldConfigInterface
        || $definition->getType() !== 'entity_reference'
        || $definition->getSetting('target_type') !== 'taxonomy_term') {
        continue;
      }
      $handler = $definition->getSetting('handler_settings');
      if (!is_array($handler)) {
        continue;
      }
      $vocab = array_key_first($handler['target_bundles'] ?? []);
      if (!is_string($vocab)) {
        continue;
      }
      $fields[$name] = [
        'label' => (string) $definition->getLabel(),
        'vocab' => $vocab,
        'auto' => !empty($handler['auto_create']),
      ];
    }

    return $fields;
  }

  /**
   * Builds the term-suggestion prompt for the bundle's taxonomy fields.
   *
   * @param array<string, array{label: string, vocab: string, auto: bool}> $fields
   *   The taxonomy fields.
   *
   * @return string
   *   The system prompt.
   */
  private function prompt(array $fields): string {
    $lines = [];
    foreach ($fields as $name => $info) {
      if ($info['auto']) {
        $lines[] = sprintf('- "%s" (%s): free tagging — propose 3-5 concise, relevant terms.', $name, $info['label']);
      }
      else {
        $existing = $this->existingTermNames($info['vocab']);
        $choices = $existing === []
          ? 'no terms exist yet, so return an empty list'
          : 'choose ONLY from: ' . implode(', ', $existing);
        $lines[] = sprintf('- "%s" (%s): %s.', $name, $info['label'], $choices);
      }
    }
    $list = implode("\n", $lines);

    return <<<PROMPT
    You suggest taxonomy terms for a piece of content. For each field below,
    propose the relevant terms:
    {$list}

    Return a single JSON object: { "<field name>": ["term", ...] }. Use exactly
    the field names above. For a "choose ONLY from" field, use only the listed
    terms verbatim; if none fit, return an empty list.
    PROMPT;
  }

  /**
   * Lists existing term names in a vocabulary (capped).
   *
   * @param string $vocab
   *   The vocabulary machine name.
   *
   * @return list<string>
   *   The term names.
   */
  private function existingTermNames(string $vocab): array {
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties(['vid' => $vocab]);
    $names = [];
    foreach ($terms as $term) {
      $names[] = (string) $term->label();
      if (count($names) >= self::MAX_EXISTING) {
        break;
      }
    }

    return $names;
  }

  /**
   * Resolves a term name to an id: match by name, or create when allowed.
   *
   * @param string $vocab
   *   The vocabulary machine name.
   * @param string $name
   *   The proposed term name.
   * @param bool $auto
   *   Whether the field auto-creates missing terms.
   *
   * @return int|null
   *   The term id, or NULL when it does not exist and may not be created.
   */
  private function resolve(string $vocab, string $name, bool $auto): ?int {
    // Term names are capped at 255 characters; clamp so an over-long AI
    // suggestion still saves instead of throwing on the entity write.
    $name = mb_substr(trim($name), 0, 255);
    if ($name === '') {
      return NULL;
    }

    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    // Name matching is case-insensitive at the database collation level, so
    // this is the dedup guard: an existing term is reused, never duplicated.
    $matches = $storage->loadByProperties(['vid' => $vocab, 'name' => $name]);
    $existing = reset($matches);
    if ($existing !== FALSE) {
      return (int) $existing->id();
    }

    if (!$auto) {
      return NULL;
    }

    $term = Term::create(['vid' => $vocab, 'name' => $name]);
    $term->save();

    return (int) $term->id();
  }

}
