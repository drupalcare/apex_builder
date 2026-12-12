<?php

declare(strict_types=1);

namespace Drupal\apex_builder_faq\Schema;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\schema_qa_page\Plugin\metatag\Tag\SchemaQAPageMainEntity;

/**
 * The FAQPage mainEntity tag, with question and answer kept as one string.
 *
 * Schema Metatag splits every nested value on the Metatag separator (a comma
 * by default) whenever Metatag offers getSeparator(), so the neverExplode()
 * list is never read and an answer with a comma became a list in the
 * JSON-LD (SchemaNameBase::processItem()). This subclass keeps `name` and
 * `text` whole and leaves every other key to the parent. It is swapped in
 * for `schema_qa_page_main_entity` by ApexBuilderFaqMetatagHooks, not
 * discovered as a plugin, so no site-wide Metatag setting changes.
 */
final class FaqMainEntityTag extends SchemaQAPageMainEntity {

  /**
   * The nested keys that hold prose and must never be split.
   */
  public const WHOLE_KEYS = ['name', 'text'];

  /**
   * Cleans one nested value, keeping prose keys whole.
   *
   * @param mixed $value
   *   The value, cleaned in place.
   * @param int|string $key
   *   The nested key the value sits under.
   */
  protected function processItem(&$value, $key = 0): void {
    if (!in_array($key, self::WHOLE_KEYS, TRUE)) {
      parent::processItem($value, $key);
      return;
    }
    // Same clean-up as the parent (plain text, trimmed, https), no explode.
    $value = trim(PlainTextOutput::renderFromHtml((string) $value));
    if ($this->secure() && str_contains($value, 'http://')) {
      $value = str_replace('http://', 'https://', $value);
    }
  }

}
