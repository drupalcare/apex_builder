<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionGroup;

use Drupal\ai\Attribute\FunctionGroup;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The group APEX Builder's content-model tools are filed under.
 *
 * Separate from `apex_design`: one answers "what does this site look like",
 * the other "what can this site hold", and they ship from different
 * drupal.org projects.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionGroup
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionGroup(
  id: 'apex_content',
  group_name: new TranslatableMarkup('APEX Builder content model'),
  description: new TranslatableMarkup('Read the content model: which content types exist, which of their fields are worth drafting, and which section types a landing page can be composed from. These tools report structure; none of them writes content.'),
)]
final class ApexContent extends PluginBase {

}
