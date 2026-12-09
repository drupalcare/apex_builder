<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

use Drupal\apex_builder_compose\Placement;

/**
 * Editor-authored guidance for a bundle: the meaning config can't express.
 *
 * Layered on top of the auto-derived structure — description, category, whether
 * to offer the bundle, where it may sit (placement), a composition hint for the
 * AI, and, for a free-form container, which bundles it should hold. Never
 * re-lists fields; those come from live config.
 */
final class BundleGuidance {

  /**
   * Constructs a BundleGuidance.
   *
   * @param string|null $description
   *   A one-line description of the bundle for the AI, or NULL.
   * @param string|null $category
   *   A grouping label (content / layout / media), or NULL.
   * @param bool $expose
   *   Whether Compose may offer this bundle; defaults to TRUE.
   * @param \Drupal\apex_builder_compose\Placement|null $placement
   *   Where the bundle may appear, or NULL to derive it from the bundle name.
   * @param string|null $hint
   *   A short composition hint for the AI (e.g. "use 3-6 panels"), or NULL.
   * @param list<string> $children
   *   For a free-form container (whose field config allows any child), the
   *   bundles it should hold; empty for non-containers and fixed containers.
   */
  public function __construct(
    public readonly ?string $description = NULL,
    public readonly ?string $category = NULL,
    public readonly bool $expose = TRUE,
    public readonly ?Placement $placement = NULL,
    public readonly ?string $hint = NULL,
    public readonly array $children = [],
  ) {}

}
