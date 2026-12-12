<?php

declare(strict_types=1);

namespace Drupal\apex_builder_service\Plugin\Field\FieldFormatter;

use Drupal\apex_builder_service\Price\ServicePrice;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\OptionsProviderInterface;

/**
 * Prints a service's starting price the way the service page does.
 *
 * For listings built from fields (Views): the price, currency and pricing
 * model go through ServicePrice::build(), the one place the price rules live,
 * and are drawn by the 'compact' variant of apex-ct-service-price.html.twig,
 * the same template the card and row modes use. So "4,000" with USD and the
 * monthly model prints "From 4,000 USD / month", and a custom quote prints
 * "Custom quote", never the raw stored string.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>>
 */
#[FieldFormatter(
  id: 'apex_service_price',
  label: new TranslatableMarkup('Service price'),
  field_types: ['string'],
)]
final class ServicePriceFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getTargetEntityTypeId() === 'node'
      && $field_definition->getName() === 'apex_service_starting_price';
  }

  /**
   * Builds the price render array for the field.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface> $items
   *   The starting-price field values.
   * @param string $langcode
   *   The language to render in.
   *
   * @return array<int, array<string, mixed>>
   *   One render array for the price, or an empty array when there is none.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $node = $items->getEntity();
    if (!$node->hasField('apex_service_currency') || !$node->hasField('apex_service_pricing_model')) {
      return [];
    }
    $model = (string) ($node->get('apex_service_pricing_model')->value ?? '');
    $model_label = '';
    $model_item = $node->get('apex_service_pricing_model')->first();
    if ($model_item instanceof OptionsProviderInterface && $model !== '') {
      $model_label = (string) ($model_item->getPossibleOptions()[$model] ?? '');
    }
    $price = (new ServicePrice())->build(
      (string) ($items->first()?->getValue()['value'] ?? ''),
      (string) ($node->get('apex_service_currency')->value ?? ''),
      $model,
      $node->language()->getId(),
    );
    if ($price === []) {
      return [];
    }
    // Everything comes from the entity's own fields; Views and the entity
    // render cache already carry the node's cache tags.
    return [
      0 => [
        '#theme' => 'apex_ct_service_price_field',
        '#price' => $price,
        '#model_label' => $model_label,
      ],
    ];
  }

}
