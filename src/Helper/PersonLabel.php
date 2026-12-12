<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Helper;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\node\NodeInterface;

/**
 * The one place a referenced person's short title is decided (D14).
 *
 * Every content type that prints a person by reference (author byline,
 * contact) goes through here: the short title, falling back to the title, with
 * the person's view access checked and its cacheability handed back.
 *
 * @see \Drupal\apex_builder\Hook\ApexBuilderPersonLabelHooks
 */
final class PersonLabel {

  /**
   * The short title when it has text, else the title.
   *
   * Pure, so it is unit tested without a Drupal bootstrap.
   */
  public static function pick(string $short_title, string $title): string {
    $short_title = trim($short_title);
    return $short_title !== '' ? $short_title : $title;
  }

  /**
   * A person's short title, falling back to their title.
   */
  public function shortTitle(NodeInterface $person): string {
    $short = $person->hasField('apex_short_title') ? (string) $person->get('apex_short_title')->value : '';
    return self::pick($short, (string) $person->label());
  }

  /**
   * The person a reference field points at, when the visitor may view them.
   *
   * Adds the person's cache tag and the access result's cacheability to
   * $cache, whether or not access is allowed.
   */
  public function person(NodeInterface $node, string $field, CacheableMetadata $cache, int $delta = 0): ?NodeInterface {
    if (!$node->hasField($field)) {
      return NULL;
    }
    $item = $node->get($field)->get($delta);
    $person = $item instanceof EntityReferenceItem ? $item->entity : NULL;
    if (!$person instanceof NodeInterface) {
      return NULL;
    }
    $access = $person->access('view', NULL, TRUE);
    $cache->addCacheableDependency($person);
    $cache->addCacheableDependency($access);
    return $access->isAllowed() ? $person : NULL;
  }

  /**
   * Replaces the link text or plain text of an entity_reference_label item.
   *
   * @param array<string, mixed> $element
   *   The formatter's render array for one item, by reference.
   * @param string $label
   *   The text to show instead.
   */
  public function swapLabel(array &$element, string $label): void {
    if (isset($element['#title'])) {
      $element['#title'] = $label;
    }
    elseif (isset($element['#plain_text'])) {
      $element['#plain_text'] = $label;
    }
  }

  /**
   * Prints every person in a reference field's build by short title.
   *
   * @param array<mixed> $build
   *   The node's render array, by reference.
   * @param \Drupal\node\NodeInterface $node
   *   The node being viewed.
   * @param string $field
   *   The person reference field.
   */
  public function applyToBuild(array &$build, NodeInterface $node, string $field): void {
    if (empty($build[$field]) || !$node->hasField($field)) {
      return;
    }
    $cache = CacheableMetadata::createFromRenderArray($build);
    foreach (array_keys($build[$field]) as $delta) {
      if (!is_int($delta) || !is_array($build[$field][$delta])) {
        continue;
      }
      $person = $this->person($node, $field, $cache, $delta);
      if ($person !== NULL) {
        $this->swapLabel($build[$field][$delta], $this->shortTitle($person));
      }
    }
    $cache->applyTo($build);
  }

}
