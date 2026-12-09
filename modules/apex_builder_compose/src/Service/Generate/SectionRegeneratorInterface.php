<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

/**
 * Regenerates the copy for a single section of a page.
 *
 * Backs the preview's per-section "Regenerate" action: the editor keeps the
 * page layout but asks the AI to rewrite one section, guided by the brief.
 */
interface SectionRegeneratorInterface {

  /**
   * Rewrites one section's fillable fields.
   *
   * @param string $brief
   *   The page brief, for context.
   * @param string $bundle
   *   The section's paragraph bundle machine name.
   *
   * @return array<string, string>
   *   The new fillable field values, validated; empty when the bundle has no
   *   fillable fields or the model returned nothing usable.
   *
   * @throws \RuntimeException
   *   When no AI provider is available or the model returns no valid JSON.
   */
  public function regenerate(string $brief, string $bundle): array;

}
