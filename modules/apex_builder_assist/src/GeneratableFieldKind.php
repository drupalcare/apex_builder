<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist;

/**
 * The kinds of field AI Studio can fill, and group in the "Skip fields" list.
 */
enum GeneratableFieldKind: string {

  // A prose field the AI writes (body, summary, specialized text).
  case Prose = 'prose';

  // A taxonomy field the AI suggests terms for.
  case Taxonomy = 'taxonomy';

  // An image field the AI fills with a placeholder.
  case Image = 'image';

  // The node title, written only when left blank.
  case Title = 'title';

}
