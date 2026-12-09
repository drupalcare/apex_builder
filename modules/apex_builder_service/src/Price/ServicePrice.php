<?php

declare(strict_types=1);

namespace Drupal\apex_builder_service\Price;

/**
 * Decides what the price of a service prints, for every value it can hold.
 *
 * The v1 templates tested the price as a string, and Twig treats '0' as false,
 * so a free service printed nothing and no pricing model had an output of its
 * own. This class is the one place the rules live (v2/service-display.md,
 * "Price figure"); the templates only draw what it returns and never test the
 * price for truthiness.
 */
final class ServicePrice {

  /**
   * A plain number as an editor types it: 4800, 4,800, 4800.50.
   */
  private const NUMERIC = '/^[0-9][0-9.,]*$/';

  /**
   * Models that read "From <price>" because the price is a floor.
   */
  private const FROM_MODELS = ['project', 'hourly', 'monthly', 'annually'];

  /**
   * The unit words appended to the currency (translated by the template).
   */
  private const UNITS = ['hourly' => 'hour', 'monthly' => 'month', 'annually' => 'year'];

  /**
   * Builds the price description.
   *
   * @param string $price
   *   The starting price as stored (may be '', '0', '4800' or free text).
   * @param string $currency
   *   The currency code as stored (may be '').
   * @param string $model
   *   The pricing model key as stored (may be '').
   * @param string $langcode
   *   The language the number is formatted for.
   *
   * @return array<string, mixed>
   *   An empty array when nothing prints, otherwise:
   *   - kind: 'number', 'free', 'quote' or 'text'.
   *   - label: 'model' (dt is the model label), 'price' (dt is "Price") or
   *     'field' (dt is the starting price field label).
   *   - from: whether "From" precedes the figure.
   *   - number: the formatted number ('' when there is none).
   *   - raw: the machine value for <data value> ('' when there is none).
   *   - currency: the currency code, only with a number.
   *   - unit: 'hour', 'month', 'year' or ''.
   *   - text: the free text, only with kind 'text'.
   */
  public function build(string $price, string $currency, string $model, string $langcode): array {
    $price = trim($price);
    $currency = trim($currency);
    $model = trim($model);
    $raw = $this->normalise($price);
    // Zero is never printed as a price: "Free" is the model's job.
    $has_number = $raw !== '' && (float) $raw > 0;

    if ($model === 'free') {
      return $this->result('free', 'price');
    }
    if ($model === 'custom_quote') {
      return $this->result('quote', 'price', [
        'number' => $has_number ? $this->format($raw, $langcode) : '',
        'raw' => $has_number ? $raw : '',
        'currency' => $has_number ? $currency : '',
      ]);
    }
    if ($has_number) {
      return $this->result('number', $model === '' ? 'field' : 'model', [
        'from' => $model === '' || in_array($model, self::FROM_MODELS, TRUE),
        'number' => $this->format($raw, $langcode),
        'raw' => $raw,
        'currency' => $currency,
        'unit' => self::UNITS[$model] ?? '',
      ]);
    }
    if ($price !== '' && $raw === '') {
      return $this->result('text', 'field', ['text' => $price]);
    }
    return [];
  }

  /**
   * The editor's number as a machine value, or '' when it is not a number.
   *
   * Accepts 4800, 4800.50 and 4,800(.50). Anything else that merely looks
   * numeric (1.500, 1,5) is ambiguous between locales and is not guessed.
   */
  private function normalise(string $price): string {
    if (preg_match(self::NUMERIC, $price) !== 1) {
      return '';
    }
    if (preg_match('/^[0-9]{1,3}(,[0-9]{3})+(\.[0-9]+)?$/', $price) === 1) {
      return str_replace(',', '', $price);
    }
    if (preg_match('/^[0-9]+(\.[0-9]+)?$/', $price) === 1) {
      return $price;
    }
    return '';
  }

  /**
   * Formats the machine value for the language (4,800 in English).
   *
   * Needs the intl extension, a stated requirement of this module: there is no
   * number_format() fallback so every host prints the same.
   */
  private function format(string $raw, string $langcode): string {
    $formatter = new \NumberFormatter($langcode, \NumberFormatter::DECIMAL);
    $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);
    $formatted = $formatter->format((float) $raw);
    return $formatted === FALSE ? $raw : $formatted;
  }

  /**
   * Fills the full result shape.
   *
   * @param string $kind
   *   The kind.
   * @param string $label
   *   Which label the dt shows.
   * @param array<string, mixed> $values
   *   Values overriding the defaults.
   *
   * @return array<string, mixed>
   *   The result.
   */
  private function result(string $kind, string $label, array $values = []): array {
    return $values + [
      'kind' => $kind,
      'label' => $label,
      'from' => FALSE,
      'number' => '',
      'raw' => '',
      'currency' => '',
      'unit' => '',
      'text' => '',
    ];
  }

}
