<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Serves `card` to anything that asks an APEX node for `teaser`.
 *
 * Core's default term page (`views.view.taxonomy_term`) asks each row for the
 * `teaser` view mode. `apex_builder` ships no `teaser` display, so core falls
 * back to the `default` display (`collectRenderDisplays()`,
 * core/lib/Drupal/Core/Entity/Entity/EntityViewDisplay.php:104-123) and the
 * whole node renders in the listing.
 *
 * A hook rather than a `teaser` display: every type carries exactly three view
 * modes (`card`, `row`, `compact`), and a teaser copied from `card` would be a
 * fourth with the same field selection. Rewriting the request also keeps the
 * wrapper class honest (`node--view-mode-card`, not `-teaser`).
 *
 * Scoped to nodes by the hook name: core fires
 * `alter(['node_view_mode', 'entity_view_mode'], ...)` from
 * `EntityViewBuilder::getBuildDefaults()` (:181).
 *
 * It never invents a render: a bundle with no enabled `card` display keeps
 * core's fallback, and only `teaser` is rewritten.
 */
final class ApexBuilderTeaserViewModeHooks {

  /**
   * The mode core's listing contexts ask for.
   *
   * Owned by core: `views.view.taxonomy_term`, search results and RSS name it.
   */
  private const REQUESTED = 'teaser';

  /**
   * The mode we answer with.
   *
   * `build-view-modes.php` owns which modes exist; this owns which plays the
   * teaser part. `card` is the grid tile a listing row needs.
   */
  private const SERVED = 'card';

  /**
   * The prefix every content type this module ships carries.
   *
   * A site's own node types, with a hand-built `teaser` display, are left
   * alone.
   */
  private const BUNDLE_PREFIX = 'apex_';

  /**
   * Constructs an ApexBuilderTeaserViewModeHooks.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the view display, to prove `card` exists before serving it.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Rewrites a request for `teaser` into a request for `card`.
   *
   * @param string $viewMode
   *   The view mode being requested, altered in place.
   * @param \Drupal\node\NodeInterface $node
   *   The node about to be rendered.
   */
  #[Hook('node_view_mode_alter')]
  public function nodeViewModeAlter(string &$viewMode, NodeInterface $node): void {
    if ($viewMode !== self::REQUESTED) {
      return;
    }

    $bundle = $node->bundle();
    if (!str_starts_with($bundle, self::BUNDLE_PREFIX)) {
      return;
    }

    $display = $this->entityTypeManager
      ->getStorage('entity_view_display')
      ->load('node.' . $bundle . '.' . self::SERVED);

    if ($display instanceof EntityViewDisplayInterface && $display->status()) {
      $viewMode = self::SERVED;
    }
  }

}
