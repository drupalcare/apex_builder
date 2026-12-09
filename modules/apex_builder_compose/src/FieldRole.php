<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose;

/**
 * What a paragraph field means for AI composition.
 *
 * Derived from the field's type and target, this is how Compose solves the
 * facts-vs-prose problem: the AI writes Text and Link fields, recurses into
 * Children, and leaves Image / Reference fields as slots for the editor.
 */
enum FieldRole: string {

  // AI-fillable prose (text_long, string, string_long, text).
  case Text = 'text';

  // A link — the AI can draft the title; the URL is usually the editor's.
  case Link = 'link';

  // An image / media reference the editor supplies.
  case Image = 'image';

  // A container: entity_reference_revisions to child paragraphs — recurse.
  case Children = 'children';

  // A reference to an existing entity (view, block, node, webform) the editor
  // wires up.
  case Reference = 'reference';

  // A fixed set of options (list_string / list_integer) — pick an allowed key.
  case Choice = 'choice';

  // A structural / styling setting that is not AI content.
  case Structural = 'structural';

}
