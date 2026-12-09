<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

/**
 * Suggests and safely resolves taxonomy terms for a content type's fields.
 *
 * The two field kinds are handled differently, safely:
 *   - free-tagging (auto_create) fields: proposed terms are matched to an
 *     existing term by name, or created — never duplicated.
 *   - fixed vocabularies: proposed terms are matched to existing terms only;
 *     nothing is ever created, so a controlled vocabulary stays controlled.
 */
interface TaxonomyTaggerInterface {

  /**
   * Resolves taxonomy field values for a node bundle.
   *
   * @param string $bundle
   *   The node bundle machine name.
   * @param string $brief
   *   The content brief the terms should describe.
   * @param list<string> $exclude
   *   Field machine names to skip entirely — never suggested, never resolved,
   *   and (for auto-create fields) never created.
   *
   * @return array<string, list<int>>
   *   Taxonomy field machine name => resolved term ids; a field is absent when
   *   nothing resolved (e.g. an empty fixed vocabulary).
   *
   * @throws \RuntimeException
   *   When no AI provider is available or the model returns no valid JSON.
   */
  public function tag(string $bundle, string $brief, array $exclude = []): array;

}
