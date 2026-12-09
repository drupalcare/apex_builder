<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist;

/**
 * The AI Assist operations a content field supports.
 */
enum AssistOperation: string {

  // Generate new field content from the title, context, and an optional hint.
  case Draft = 'draft';

  // Rewrite the field's existing text to be clearer and more polished.
  case Improve = 'improve';

}
