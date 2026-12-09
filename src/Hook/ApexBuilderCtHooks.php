<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * The shared look of the ten styled content types.
 *
 * One place decides "is this a styled type" from a constant list;
 * `landing_page` and `page` are deliberately not in it. It picks the family
 * template (`node--apex-ct--<mode>`), hands the templates the icon path data
 * and attaches the `ct-family` library on the node's own render array, so the
 * library bubbles into Views rows with the node's cache tags.
 *
 * `scripts/check-ct-family.py` fails when STYLED_BUNDLES and the submodules
 * on disk disagree.
 */
final class ApexBuilderCtHooks {

  /**
   * The bundles that get the family look.
   */
  public const STYLED_BUNDLES = [
    'apex_article',
    'apex_service',
    'apex_event',
    'apex_location',
    'apex_person',
    'apex_testimonial',
    'apex_case_study',
    'apex_resource',
    'apex_faq',
    'apex_announcement',
    'apex_page',
  ];

  /**
   * The term reference fields printed as a list of chips.
   */
  public const TERM_FIELDS = ['apex_category', 'apex_tags'];

  /**
   * The view modes that have a family template.
   */
  public const MODES = ['card', 'row', 'compact', 'full'];

  /**
   * The view modes that get the per-type, per-mode parent class (D16).
   *
   * The family templates cover MODES; the testimonial adds `quote` with its
   * own template, and still gets the same class.
   */
  public const CLASS_MODES = ['card', 'row', 'compact', 'full', 'quote'];

  /**
   * Icon path data by icon name, read once per request.
   *
   * @var array<string, string>|null
   */
  private ?array $icons = NULL;

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly ExtensionPathResolver $pathResolver,
  ) {}

  /**
   * Points a styled bundle's listing and full views at the family template.
   *
   * It is a suggestion added last, so a theme's bundle-specific template
   * written as `node--apex-article.html.twig` loses to it.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter')]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if (!$node instanceof NodeInterface || !$this->isStyled($node->bundle(), $mode)) {
      return;
    }
    $suggestions[] = 'node__apex_ct__' . $mode;
  }

  /**
   * Gives the family templates their icon path data and the parent class.
   *
   * The parent class (D16) `apex-<type>-<mode>` is added here and nowhere
   * else: a type's CSS scopes every rule under it, so two types or two modes
   * never collide. Templates must not hand-write it.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    $mode = $variables['view_mode'] ?? '';
    if (!$node instanceof NodeInterface || !is_string($mode)) {
      return;
    }
    // The page's private CSS class, in every view mode (owner, 2026-11-01).
    // Here because a module may implement preprocess_node only once.
    $private = ApexBuilderCssClassHooks::of($node);
    if ($private !== '') {
      $variables['attributes']['class'][] = $private;
    }
    if ($this->isStyled($node->bundle(), $mode)) {
      $variables['apex_ct_icons'] = $this->icons();
    }
    if (in_array($node->bundle(), self::STYLED_BUNDLES, TRUE) && in_array($mode, self::CLASS_MODES, TRUE)) {
      $variables['attributes']['class'][] = self::parentClass($node->bundle(), $mode);
    }
  }

  /**
   * The unique class of a styled node: `apex-<type>-<mode>` (owner rule D16).
   *
   * The type is the bundle without its `apex_` prefix, underscores as dashes
   * (`apex_case_study` becomes `case-study`); the default view mode is `full`.
   *
   * @param string $bundle
   *   The node bundle, such as `apex_case_study`.
   * @param string $mode
   *   The view mode, such as `card`.
   *
   * @return string
   *   For example `apex-case-study-card`.
   */
  public static function parentClass(string $bundle, string $mode): string {
    $type = str_replace('_', '-', preg_replace('/^apex_/', '', $bundle) ?? $bundle);
    return 'apex-' . $type . '-' . ($mode === 'default' ? 'full' : $mode);
  }

  /**
   * Attaches the family library to a styled node.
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
    if ($entity instanceof NodeInterface && $this->isStyled($entity->bundle(), $view_mode)) {
      $build['#attached']['library'][] = 'apex_builder/ct-family';
    }
  }

  /**
   * Whether a bundle in a view mode gets the family look.
   */
  private function isStyled(string $bundle, string $mode): bool {
    return in_array($bundle, self::STYLED_BUNDLES, TRUE)
      && in_array($mode, self::MODES, TRUE);
  }

  /**
   * The path data of every shipped icon, by icon name.
   *
   * The files in `icons/material` are the one source; only the `d` attribute
   * is used, so the markup around it is ours and the output is autoescaped.
   *
   * @return array<string, string>
   *   Icon name => SVG path data.
   */
  private function icons(): array {
    if ($this->icons !== NULL) {
      return $this->icons;
    }
    // The one home of the icon files; a type submodule ships none of its own.
    $dir = $this->pathResolver->getPath('module', 'apex_builder') . '/icons/material';
    $this->icons = [];
    foreach (glob($dir . '/*.svg') ?: [] as $file) {
      $svg = file_get_contents($file);
      if ($svg !== FALSE && preg_match('/<path[^>]*\sd="([^"]+)"/', $svg, $match) === 1) {
        $this->icons[basename($file, '.svg')] = $match[1];
      }
    }
    return $this->icons;
  }

}
