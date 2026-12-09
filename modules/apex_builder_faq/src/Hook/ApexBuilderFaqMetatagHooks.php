<?php

declare(strict_types=1);

namespace Drupal\apex_builder_faq\Hook;

use Drupal\apex_builder_faq\Schema\FaqMainEntityTag;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Keeps FAQ answers whole in the FAQPage JSON-LD.
 */
final class ApexBuilderFaqMetatagHooks {

  /**
   * The Schema Metatag tag that carries the question and its answer.
   */
  private const TAG_ID = 'schema_qa_page_main_entity';

  /**
   * Swaps the mainEntity tag class for the one that does not split prose.
   *
   * @param array<string, array<string, mixed>> $definitions
   *   The Metatag tag plugin definitions, keyed by plugin id.
   */
  #[Hook('metatag_tags_alter')]
  public function tagsAlter(array &$definitions): void {
    if (isset($definitions[self::TAG_ID])) {
      $definitions[self::TAG_ID]['class'] = FaqMainEntityTag::class;
    }
  }

}
