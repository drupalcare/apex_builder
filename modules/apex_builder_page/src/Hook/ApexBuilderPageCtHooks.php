<?php

declare(strict_types=1);

namespace Drupal\apex_builder_page\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\node\NodeInterface;

/**
 * The page's own templates and look, on top of the content-type family.
 *
 * The card uses the family template. The full page (lede, picture, prose and
 * "more" beside a picture / topics / share aside), the row (no date, category
 * as the eyebrow) and the compact (category as the one meta line) need page
 * templates.
 *
 * @see \Drupal\apex_builder\Hook\ApexBuilderCtHooks
 */
final class ApexBuilderPageCtHooks {

  /**
   * The bundle these hooks serve.
   */
  private const BUNDLE = 'apex_page';

  /**
   * The view modes that have a page template in this module.
   */
  private const MODES = ['row', 'compact', 'full'];

  /**
   * Registers the page templates.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (self::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_page'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Makes the page template win over the family template.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter', order: Order::Last)]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if ($node instanceof NodeInterface
      && $node->bundle() === self::BUNDLE
      && in_array($mode, self::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_page';
    }
  }

  /**
   * Attaches the page library next to the family library.
   *
   * @param array<string, mixed> $build
   *   The node's render array, by reference.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node.
   * @param \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display
   *   The display being used.
   * @param string $view_mode
   *   The view mode.
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($entity instanceof NodeInterface
      && $entity->bundle() === self::BUNDLE
      && in_array($view_mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_page/page';
    }
  }

  /**
   * Moves a comment-type field out of "more" so the template prints it after.
   *
   * A site that adds a comment field to pages gets it after the "more" section,
   * styled by apex_comment (display spec section 2, family NEW 1c).
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface
      || $node->bundle() !== self::BUNDLE
      || ($variables['view_mode'] ?? '') !== 'full') {
      return;
    }
    foreach ($node->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() === 'comment' && isset($variables['content'][$name])) {
        $variables['apex_ct_comments'][$name] = $variables['content'][$name];
        unset($variables['content'][$name]);
      }
    }
  }

}
