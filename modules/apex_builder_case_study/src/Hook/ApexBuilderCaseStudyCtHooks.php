<?php

declare(strict_types=1);

namespace Drupal\apex_builder_case_study\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\node\NodeInterface;

/**
 * Family templates and style sheet of apex_case_study.
 *
 * The parent picks `node--apex-ct--<mode>` for every styled type. This type
 * lists other fields, so it adds a more specific suggestion
 * (`node--apex-ct--<mode>--apex-case-study`)
 * after the parent\'s, and attaches its own library on the node\'s render
 * array so the CSS bubbles into Views rows.
 */
final class ApexBuilderCaseStudyCtHooks {

  /**
   * The bundle this class serves.
   */
  private const BUNDLE = 'apex_case_study';

  /**
   * The three numbered story chapters, in page order.
   */
  private const CHAPTERS = [
    'apex_case_study_challenge',
    'apex_case_study_approach',
    'apex_case_study_results',
  ];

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
      $definitions['node__apex_ct__' . $mode . '__apex_case_study'] = ['base hook' => 'node'];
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
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_case_study';
    }
  }

  /**
   * Builds the story chapters and the jump list for the full page.
   *
   * A chapter whose text starts with an h2 keeps the editor's heading; any
   * other chapter gets its field label as the h2. The jump list names each
   * printed chapter (and the notes) by that heading.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface || $node->bundle() !== self::BUNDLE || ($variables['view_mode'] ?? '') !== 'full') {
      return;
    }
    $content = $variables['content'] ?? [];
    $chapters = [];
    $toc = [];
    $step = 0;
    foreach (self::CHAPTERS as $field) {
      if (!isset($content[$field]) || $node->get($field)->isEmpty()) {
        continue;
      }
      $step++;
      $heading = $this->heading($node, $field);
      $chapters[$field] = [
        'step' => sprintf('%02d', $step),
        'id' => 'apex-ct-cs-' . $node->id() . '-' . $step,
        'own_heading' => $heading['own'],
        'label' => $heading['text'],
      ];
      $toc[] = [
        'step' => sprintf('%02d', $step),
        'id' => $chapters[$field]['id'],
        'text' => $heading['text'],
      ];
    }
    $notes = [];
    if (isset($content['apex_body']) && !$node->get('apex_body')->isEmpty()) {
      $notes = [
        'id' => 'apex-ct-cs-' . $node->id() . '-notes',
        'text' => $this->heading($node, 'apex_body')['text'],
      ];
      $toc[] = ['step' => '', 'id' => $notes['id'], 'text' => $notes['text']];
    }
    $variables['apex_ct_case_study'] = [
      'chapters' => $chapters,
      'notes' => $notes,
      'toc' => $toc,
    ];
  }

  /**
   * The heading of a long-text field: the editor's first h2, else the label.
   *
   * @return array{own: bool, text: string}
   *   Whether the text starts with its own h2, and the heading text.
   */
  private function heading(NodeInterface $node, string $field): array {
    $item = $node->get($field);
    $label = (string) $item->getFieldDefinition()->getLabel();
    $value = trim((string) ($item->first()?->get('value')->getValue() ?? ''));
    $text = $label;
    if (preg_match('/<h2\b[^>]*>(.*?)<\/h2>/is', $value, $match) === 1) {
      $found = trim(Html::decodeEntities(strip_tags($match[1])));
      if ($found !== '') {
        $text = $found;
      }
    }
    return [
      'own' => preg_match('/^<h2\b/i', $value) === 1,
      'text' => $text,
    ];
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
      $build['#attached']['library'][] = 'apex_builder_case_study/ct';
    }
  }

}
