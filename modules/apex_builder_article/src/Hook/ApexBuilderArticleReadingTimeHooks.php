<?php

declare(strict_types=1);

namespace Drupal\apex_builder_article\Hook;

use Drupal\apex_builder_article\ReadingTime;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Sets an article's reading time from its body on every save.
 *
 * The field is hidden on the edit form: the number is derived, never typed,
 * so an edited body always shows the right minutes, per translation. An empty
 * body clears it.
 *
 * @see \Drupal\apex_builder_article\ReadingTime
 */
final class ApexBuilderArticleReadingTimeHooks {

  /**
   * Fills apex_article_reading_time before an article is saved.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity being saved.
   */
  #[Hook('node_presave')]
  public function nodePresave(EntityInterface $entity): void {
    if (!$entity instanceof NodeInterface || $entity->bundle() !== 'apex_article'
      || !$entity->hasField('apex_article_reading_time') || !$entity->hasField('apex_body')) {
      return;
    }
    // The body is translatable, so each language reads for its own length.
    foreach ($entity->getTranslationLanguages() as $langcode => $language) {
      $translation = $entity->getTranslation($langcode);
      $minutes = ReadingTime::minutes((string) $translation->get('apex_body')->value);
      $translation->set('apex_article_reading_time', $minutes > 0 ? $minutes : NULL);
    }
  }

}
