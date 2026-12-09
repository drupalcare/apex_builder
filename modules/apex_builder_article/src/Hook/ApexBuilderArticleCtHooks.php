<?php

declare(strict_types=1);

namespace Drupal\apex_builder_article\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;

/**
 * The article's own templates and look, on top of the content-type family.
 *
 * Core display config cannot put the category, author, date and reading time
 * on one line, so the card, row and full view modes use article templates.
 * The compact mode needs none: it uses the family template.
 *
 * @see \Drupal\apex_builder\Hook\ApexBuilderCtHooks
 */
final class ApexBuilderArticleCtHooks {

  /**
   * The bundle these hooks serve.
   */
  private const BUNDLE = 'apex_article';

  /**
   * The view modes that have an article template in this module.
   */
  private const MODES = ['card', 'row', 'full'];

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route, to find the article page being built.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Registers the article templates.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (self::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_article'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Makes the article template win over the family template.
   *
   * The family suggestion is added by apex_builder and would otherwise be the
   * most specific one; this runs last and puts the article suggestion after it.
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
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_article';
    }
  }

  /**
   * Attaches the article library next to the family library.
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
      $build['#attached']['library'][] = 'apex_builder_article/article';
    }
  }

  /**
   * Gives the full template the author's portrait and role, and the comments.
   *
   * A referenced person rendered in its own compact mode would print an h3
   * inside the byline and break the heading order, so the label formatter keeps
   * the name and this adds the portrait and role (NEW 1b). The person's cache
   * metadata (node tag, view access) rides on both render arrays, so a portrait
   * or role change invalidates the article. A comment-type field a site added
   * is moved out of "more" so the template prints it after (NEW 1c).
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
    $this->addAuthorParts($node, $variables);
    foreach ($node->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() === 'comment' && isset($variables['content'][$name])) {
        $variables['apex_ct_comments'][$name] = $variables['content'][$name];
        unset($variables['content'][$name]);
      }
    }
  }

  /**
   * Marks an article page that has no second sidebar (display spec 2c).
   *
   * The type CSS centers breadcrumb, title and article on one measure when the
   * class is present. The class follows the page's own block placement, which
   * already varies the page cache.
   *
   * @param array<string, mixed> $variables
   *   The html template variables, by reference.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $node = $this->routeMatch->getParameter('node');
    if ($this->routeMatch->getRouteName() !== 'entity.node.canonical'
      || !$node instanceof NodeInterface
      || $node->bundle() !== self::BUNDLE) {
      return;
    }
    $sidebar = $variables['page']['sidebar_second'] ?? [];
    $blocks = array_filter(array_keys($sidebar), static fn ($key): bool => !str_starts_with((string) $key, '#'));
    if ($blocks === []) {
      $variables['attributes']['class'][] = 'apex-article-page';
    }
  }

  /**
   * Adds the author's portrait and role to the template variables.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The article.
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  private function addAuthorParts(NodeInterface $node, array &$variables): void {
    $person = $node->hasField('apex_author') ? $node->get('apex_author')->entity : NULL;
    if (!$person instanceof NodeInterface) {
      return;
    }
    $access = $person->access('view', NULL, TRUE);
    $metadata = CacheableMetadata::createFromObject($person)->merge(CacheableMetadata::createFromObject($access));
    if (!$access->isAllowed()) {
      return;
    }
    if ($person->hasField('apex_featured_image') && !$person->get('apex_featured_image')->isEmpty()) {
      $portrait = $person->get('apex_featured_image')->view([
        'type' => 'apex_responsive_image',
        'label' => 'hidden',
        'settings' => ['apex_responsive_image_mode' => 'apex_square', 'image_link' => ''],
      ]);
      $metadata->applyTo($portrait);
      $variables['apex_ct_author_portrait'] = $portrait;
    }
    if ($person->hasField('apex_person_role') && !$person->get('apex_person_role')->isEmpty()) {
      $role = ['#plain_text' => (string) $person->get('apex_person_role')->value];
      $metadata->applyTo($role);
      $variables['apex_ct_author_role'] = $role;
    }
  }

}
