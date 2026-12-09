<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Renders a listing row's headline as a linked `<h3>`.
 *
 * The three listing view modes each nominate one field as the row's headline
 * (`title` on `card` and `row`, `apex_short_title` on `compact`). A field
 * formatter cannot wrap a value in a heading, so this hook points those
 * fields at a template that does.
 *
 * Scoped by view mode, not field name alone: the same `title` field renders on
 * the full node page, where the heading is the page's `<h1>`.
 *
 * It is a suggestion, so a theme template still wins.
 */
final class ApexBuilderListingHeadingHooks {

  /**
   * The view modes whose rows carry a headline.
   *
   * `build-view-modes.php` owns which field is the headline in each mode; this
   * owns which modes have one.
   */
  private const LISTING_MODES = ['card', 'row', 'compact'];

  /**
   * The fields that can play the headline part.
   */
  private const HEADLINE_FIELDS = ['title', 'apex_short_title'];

  /**
   * Registers the templates this module ships.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [
      'field__apex_listing_heading' => [
        'base hook' => 'field',
      ],
      'field__apex_ct_terms' => [
        'base hook' => 'field',
      ],
    ];
    // The family node templates (see ApexBuilderCtHooks). Drupal allows one
    // theme hook implementation per module, so they are registered here.
    foreach (ApexBuilderCtHooks::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Falls back to the title when a compact row has no short title.
   *
   * `compact` promotes `apex_short_title` and hides the title, which would
   * leave the row headless when no short title is written. A display cannot
   * express "this field, unless empty", so the substitution happens at render
   * time. It substitutes rather than adds: a row shows exactly one heading.
   *
   * @param array<string, mixed> $build
   *   The render array, by reference.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity being viewed.
   * @param \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display
   *   The display being used, and the thing that knows the view mode.
   */
  #[Hook('entity_view_alter')]
  public function entityViewAlter(
    array &$build,
    $entity,
    $display,
  ): void {
    // Three parameters, matching core's signature; the view mode comes off the
    // display.
    if ($display->getMode() !== 'compact'
      || $display->getTargetEntityTypeId() !== 'node') {
      return;
    }
    // Already headed: the short title is written and rendered.
    if (!empty($build['apex_short_title'][0])) {
      return;
    }
    if (!$entity instanceof NodeInterface) {
      return;
    }

    $component = $display->getComponent('apex_short_title');
    $build['apex_short_title'] = $entity->get('title')->view([
      'type' => 'string',
      'label' => 'hidden',
      'settings' => ['link_to_entity' => TRUE],
    ]);
    // The substitute keeps the original's weight and still gets the <h3>.
    $build['apex_short_title']['#weight'] = $component['weight'] ?? 0;
    $build['apex_short_title']['#field_name'] = 'apex_short_title';
    $build['apex_short_title']['#view_mode'] = 'compact';
  }

  /**
   * Points a listing row's headline field at the heading template.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The field's render variables.
   */
  #[Hook('theme_suggestions_field_alter')]
  public function fieldSuggestions(array &$suggestions, array $variables): void {
    $element = $variables['element'] ?? [];

    if (($element['#entity_type'] ?? '') !== 'node') {
      return;
    }
    // The shared terms list of the family (see ApexBuilderCtHooks).
    if (in_array($element['#field_name'] ?? '', ApexBuilderCtHooks::TERM_FIELDS, TRUE)
      && in_array($element['#bundle'] ?? '', ApexBuilderCtHooks::STYLED_BUNDLES, TRUE)
      && in_array($element['#view_mode'] ?? '', ApexBuilderCtHooks::MODES, TRUE)) {
      $suggestions[] = 'field__apex_ct_terms';
      return;
    }
    if (!in_array($element['#field_name'] ?? '', self::HEADLINE_FIELDS, TRUE)) {
      return;
    }
    if (!in_array($element['#view_mode'] ?? '', self::LISTING_MODES, TRUE)) {
      return;
    }

    // Last, because the most specific suggestion wins.
    $suggestions[] = 'field__apex_listing_heading';
  }

}
