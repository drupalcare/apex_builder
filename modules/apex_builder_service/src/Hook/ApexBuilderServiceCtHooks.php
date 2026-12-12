<?php

declare(strict_types=1);

namespace Drupal\apex_builder_service\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\apex_builder_service\Price\ServicePrice;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\TypedData\OptionsProviderInterface;
use Drupal\node\NodeInterface;

/**
 * Family templates and style sheet of apex_service.
 *
 * The parent picks `node--apex-ct--<mode>` for every styled type. This type
 * lists other fields, so it adds a more specific suggestion
 * (`node--apex-ct--<mode>--apex-service`)
 * after the parent\'s, and attaches its own library on the node\'s render
 * array so the CSS bubbles into Views rows.
 */
final class ApexBuilderServiceCtHooks {

  /**
   * The bundle this class serves.
   */
  private const BUNDLE = 'apex_service';

  /**
   * Registers the four type templates and the price field template.
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (ApexBuilderCtHooks::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_service'] = ['base hook' => 'node'];
    }
    // The price as one field, for listings built from fields
    // (\Drupal\apex_builder_service\Plugin\Field\FieldFormatter\ServicePriceFormatter).
    $definitions['apex_ct_service_price_field'] = [
      'variables' => ['price' => [], 'model_label' => ''],
    ];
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
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_service';
    }
  }

  /**
   * Describes the price once, for the full page and the three listing modes.
   *
   * Sets `apex_ct_service.price` (see
   * \Drupal\apex_builder_service\Price\ServicePrice)
   * and `apex_ct_service.model_label`. The templates draw it and never test
   * the stored price for truthiness (the v1 defect: '0' printed nothing).
   * Cache: everything comes from the node's own fields, so the node's cache
   * tags already cover it.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface || $node->bundle() !== self::BUNDLE
      || !in_array($variables['view_mode'] ?? '', ApexBuilderCtHooks::MODES, TRUE)) {
      return;
    }
    $model = (string) ($node->get('apex_service_pricing_model')->value ?? '');
    $model_label = '';
    $item = $node->get('apex_service_pricing_model')->first();
    if ($item instanceof OptionsProviderInterface && $model !== '') {
      $model_label = (string) ($item->getPossibleOptions()[$model] ?? '');
    }
    $variables['apex_ct_service'] = [
      'price' => (new ServicePrice())->build(
        (string) ($node->get('apex_service_starting_price')->value ?? ''),
        (string) ($node->get('apex_service_currency')->value ?? ''),
        $model,
        $node->language()->getId(),
      ),
      'model_label' => $model_label,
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
      $build['#attached']['library'][] = 'apex_builder_service/ct';
    }
  }

}
