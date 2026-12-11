<?php

declare(strict_types=1);

namespace Drupal\apex_builder_faq\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\node\NodeInterface;
use Drupal\views\ViewExecutable;

/**
 * Family templates and style sheet of apex_faq.
 *
 * The parent picks `node--apex-ct--<mode>` for every styled type. The FAQ
 * lists other fields (no picture anywhere, first tag only), so it adds a more
 * specific suggestion (`node--apex-ct--<mode>--apex-faq`) after the parent's,
 * and attaches its own library on the node's render array so the CSS bubbles
 * into Views rows. Preprocess adds the plain-text summary the card and row
 * print
 * (an answer can start with a heading, which `text_trimmed` would keep) and
 * whether the FAQ index route exists, for the full page's "All questions" link.
 */
final class ApexBuilderFaqCtHooks {

  /**
   * The bundle this class serves.
   */
  private const BUNDLE = 'apex_faq';

  /**
   * The index route the full page links to.
   */
  private const INDEX_ROUTE = 'view.apex_vl_faq_index.page_index';

  /**
   * The listing summary length per view mode, in characters.
   */
  private const SUMMARY_LENGTH = ['card' => 140, 'row' => 180];

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Routing\RouteProviderInterface $routeProvider
   *   The route provider, to find out whether the FAQ index page exists.
   */
  public function __construct(
    private readonly RouteProviderInterface $routeProvider,
  ) {}

  /**
   * Registers the four type templates (one theme hook implementation each).
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (ApexBuilderCtHooks::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_faq'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Adds the type suggestion after the parent's family suggestion.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter', order: new OrderAfter(modules: ['apex_builder']))]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if ($node instanceof NodeInterface && $node->bundle() === self::BUNDLE
      && in_array($mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_faq';
    }
  }

  /**
   * Attaches the type library to the node.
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
    if ($entity instanceof NodeInterface && $entity->bundle() === self::BUNDLE
      && in_array($view_mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_faq/ct';
      if ($view_mode === 'full') {
        // The "All questions" link exists only while the index view does.
        $build['#cache']['tags'][] = 'config:views.view.apex_vl_faq_index';
      }
    }
  }

  /**
   * Attaches the type library to the accordion index and its block.
   *
   * The accordion rows are fields, not nodes, so no node_view reaches them.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view being rendered.
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if ($view->id() === 'apex_vl_faq_index') {
      $view->element['#attached']['library'][] = 'apex_builder_faq/ct';
    }
  }

  /**
   * Gives the templates the listing summary and the index link flag.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    $mode = (string) ($variables['view_mode'] ?? '');
    if (!$node instanceof NodeInterface || $node->bundle() !== self::BUNDLE) {
      return;
    }
    if (isset(self::SUMMARY_LENGTH[$mode])) {
      $variables['apex_ct_faq_summary'] = $this->summary($node, self::SUMMARY_LENGTH[$mode]);
    }
    if ($mode === 'full') {
      $variables['apex_ct_faq_index'] = $this->routeProvider->getRoutesByNames([self::INDEX_ROUTE]) !== [];
      foreach ($node->getFieldDefinitions() as $name => $definition) {
        if ($definition->getType() === 'comment' && isset($variables['content'][$name])) {
          $variables['apex_ct_comments'][$name] = $variables['content'][$name];
          unset($variables['content'][$name]);
        }
      }
    }
  }

  /**
   * The answer's paragraphs as plain text, cut on a word boundary.
   *
   * Headings, lists and quotes are skipped (a card is a teaser, not a copy of
   * the answer). The text goes through the field's text format first, so the
   * summary never shows markup the format would have stripped.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The FAQ.
   * @param int $length
   *   The longest summary, in characters, ellipsis included.
   *
   * @return array<string, string>|null
   *   A plain-text render array, or NULL when the answer has no paragraph.
   */
  private function summary(NodeInterface $node, int $length): ?array {
    if (!$node->hasField('apex_faq_answer') || $node->get('apex_faq_answer')->isEmpty()) {
      return NULL;
    }
    $processed = (string) $node->get('apex_faq_answer')->first()->get('processed')->getValue();
    $paragraphs = [];
    foreach (Html::load($processed)->getElementsByTagName('p') as $paragraph) {
      $text = trim((string) preg_replace('/\s+/u', ' ', $paragraph->textContent));
      if ($text !== '') {
        $paragraphs[] = $text;
      }
    }
    if ($paragraphs === []) {
      return NULL;
    }
    return ['#plain_text' => Unicode::truncate(implode(' ', $paragraphs), $length, TRUE, TRUE)];
  }

}
