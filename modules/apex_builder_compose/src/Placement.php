<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose;

/**
 * Where a bundle may appear in a composed page.
 *
 * Solves the "section belongs in its parent" rule: child-only bundles (the
 * *_section types) are never offered at the top level or in an unrelated
 * container — only inside the container that lists them as an allowed child.
 */
enum Placement: string {

  // May be a top-level section on the page (and, if allowed, a child too).
  case Top = 'top';

  // Only valid inside its designated parent container, never top-level.
  case Child = 'child';

}
