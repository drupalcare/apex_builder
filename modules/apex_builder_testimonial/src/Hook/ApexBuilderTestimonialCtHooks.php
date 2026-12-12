<?php

declare(strict_types=1);

namespace Drupal\apex_builder_testimonial\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Render\Element;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;

/**
 * Family templates, icons and style sheet of apex_testimonial.
 *
 * The parent picks `node--apex-ct--<mode>` for every styled type. This type
 * lists other fields, so it adds a more specific suggestion
 * (`node--apex-ct--<mode>--apex-testimonial`)
 * after the parent\'s, and attaches its own library on the node\'s render
 * array so the CSS bubbles into Views rows.
 */
final class ApexBuilderTestimonialCtHooks {

  /**
   * The bundle this class serves.
   */
  private const BUNDLE = 'apex_testimonial';

  /**
   * The view modes with a type template: the family four plus the embed.
   *
   * The parent's MODES stays the family list; `quote` (NEW-T2, D5) belongs to
   * this type, and case_study embeds it.
   */
  private const MODES = [...ApexBuilderCtHooks::MODES, 'quote'];

  /**
   * The view modes that print the quote's first paragraph (NEW-T1).
   */
  private const EXCERPT_MODES = ['card', 'row', 'quote'];

  /**
   * Registers the four type templates (one theme hook implementation each).
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (self::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_testimonial'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Gives card, row and quote the first paragraph of the quote (NEW-T1).
   *
   * The full page also gets the company address, so the template can make the
   * company name the link (one text, not company plus a second link title).
   *
   * `text_trimmed` keeps a leading heading and cuts through a list, so the
   * card and the embedded voice would show "What changed for us". The excerpt
   * is plain text (the template autoescapes it); empty when no paragraph is
   * found, and then the templates fall back to the formatter output.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    $mode = $variables['view_mode'] ?? '';
    if (!$node instanceof NodeInterface || $node->bundle() !== self::BUNDLE) {
      return;
    }
    $this->setAvatarAlt($variables, $node);
    if ($mode === 'full') {
      $variables['apex_testimonial_company_href'] = $this->companyHref($node);
    }
    if (!in_array($mode, self::EXCERPT_MODES, TRUE)) {
      return;
    }
    $variables['apex_testimonial_excerpt'] = $this->excerpt((string) ($node->get('apex_testimonial_quote')->value ?? ''));
  }

  /**
   * Sets the avatar's alt text to the author's name.
   *
   * The stored alt of the photo is the testimonial's title, which describes
   * the quote, not the person. The name is changed on the rendered image, not
   * on the field item, so nothing is saved back.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   * @param \Drupal\node\NodeInterface $node
   *   The testimonial.
   */
  private function setAvatarAlt(array &$variables, NodeInterface $node): void {
    $name = trim((string) ($node->get('apex_testimonial_author_name')->value ?? ''));
    if ($name === '' || !isset($variables['content']['apex_featured_image'])) {
      return;
    }
    foreach (Element::children($variables['content']['apex_featured_image']) as $delta) {
      if (isset($variables['content']['apex_featured_image'][$delta]['#image'])) {
        $variables['content']['apex_featured_image'][$delta]['#image']['#alt'] = $name;
      }
    }
  }

  /**
   * The company site address, safe for an href, for the company name link.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The testimonial.
   *
   * @return string
   *   The address, or an empty string when the field is empty.
   */
  private function companyHref(NodeInterface $node): string {
    $item = $node->get('apex_testimonial_company_url')->first();
    if (!$item instanceof LinkItemInterface || $item->isEmpty()) {
      return '';
    }
    return UrlHelper::stripDangerousProtocols($item->getUrl()->toString());
  }

  /**
   * The text of the first paragraph of a quote value.
   *
   * @param string $value
   *   The stored quote: HTML, or plain text with blank-line paragraphs.
   *
   * @return string
   *   Plain text, or an empty string when no paragraph is found.
   */
  private function excerpt(string $value): string {
    $paragraph = '';
    if (preg_match('/<p[\s>].*?<\/p>/is', $value, $match) === 1) {
      $paragraph = $match[0];
    }
    elseif (!preg_match('/<\s*(h[1-6]|ul|ol|table|blockquote)[\s>]/i', $value)) {
      $paragraph = preg_split('/\R\s*\R/', trim($value))[0] ?? '';
    }
    $text = Html::decodeEntities(strip_tags($paragraph));
    return trim((string) preg_replace('/\s+/', ' ', $text));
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
      && in_array($mode, self::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_testimonial';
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
      && in_array($view_mode, self::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_testimonial/ct';
    }
  }

}
