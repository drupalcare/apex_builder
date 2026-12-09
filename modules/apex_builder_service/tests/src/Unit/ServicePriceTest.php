<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_service\Unit;

use Drupal\apex_builder_service\Price\ServicePrice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins what the price of a service prints for every value it can hold.
 *
 * The v1 defect: "0" is false in Twig, so every free service printed nothing.
 */
#[Group('apex_builder_service')]
final class ServicePriceTest extends TestCase {

  /**
   * Each case: price, currency, model, then the expected subset of the result.
   *
   * @return array<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>
   *   The cases.
   */
  public static function cases(): array {
    return [
      'fixed number' => [
        '4800', 'USD', 'fixed',
        [
          'kind' => 'number',
          'label' => 'model',
          'from' => FALSE,
          'number' => '4,800',
          'raw' => '4800',
          'currency' => 'USD',
          'unit' => '',
        ],
      ],
      'project has From' => [
        '4800', 'USD', 'project',
        [
          'kind' => 'number',
          'from' => TRUE,
          'unit' => '',
        ],
      ],
      'hourly has unit' => [
        '4800', 'USD', 'hourly',
        [
          'from' => TRUE,
          'unit' => 'hour',
        ],
      ],
      'monthly has unit' => [
        '4800', 'USD', 'monthly',
        [
          'unit' => 'month',
        ],
      ],
      'annually has unit' => [
        '4800', 'USD', 'annually',
        [
          'unit' => 'year',
        ],
      ],
      'typed thousands' => [
        '4,800', 'USD', 'fixed',
        [
          'number' => '4,800',
          'raw' => '4800',
        ],
      ],
      'decimals' => [
        '4800.5', 'EUR', 'fixed',
        [
          'number' => '4,800.5',
          'raw' => '4800.5',
        ],
      ],
      'free with zero (the v1 defect)' => [
        '0', 'USD', 'free',
        [
          'kind' => 'free',
          'label' => 'price',
          'number' => '',
          'currency' => '',
        ],
      ],
      'free with empty price' => [
        '', '', 'free',
        [
          'kind' => 'free',
        ],
      ],
      'free ignores a number' => [
        '99', 'USD', 'free',
        [
          'kind' => 'free',
          'number' => '',
        ],
      ],
      'custom quote, no number' => [
        '', '', 'custom_quote',
        [
          'kind' => 'quote',
          'label' => 'price',
          'number' => '',
        ],
      ],
      'custom quote with a floor' => [
        '4800', 'USD', 'custom_quote',
        [
          'kind' => 'quote',
          'number' => '4,800',
          'raw' => '4800',
          'currency' => 'USD',
        ],
      ],
      'no model, number' => [
        '500', 'USD', '',
        [
          'kind' => 'number',
          'label' => 'field',
          'from' => TRUE,
          'number' => '500',
        ],
      ],
      'no model, free text' => [
        'Contact for quote', '', '',
        [
          'kind' => 'text',
          'label' => 'field',
          'text' => 'Contact for quote',
          'number' => '',
        ],
      ],
      'fixed with free text' => [
        'Ask us', 'USD', 'fixed',
        [
          'kind' => 'text',
          'text' => 'Ask us',
        ],
      ],
      'ambiguous 1,5 is text' => [
        '1,5', 'USD', 'fixed',
        [
          'kind' => 'text',
          'text' => '1,5',
        ],
      ],
    ];
  }

  /**
   * Every case prints what the table in the display spec says.
   *
   * @param string $price
   *   The stored price.
   * @param string $currency
   *   The stored currency.
   * @param string $model
   *   The stored model key.
   * @param array<string, mixed> $expected
   *   The expected subset of the result.
   */
  #[DataProvider('cases')]
  public function testBuild(string $price, string $currency, string $model, array $expected): void {
    $result = (new ServicePrice())->build($price, $currency, $model, 'en');
    foreach ($expected as $key => $value) {
      $this->assertSame($value, $result[$key], $key);
    }
  }

  /**
   * Nothing prints when there is no price and no model.
   */
  public function testEmptyPrintsNothing(): void {
    $this->assertSame([], (new ServicePrice())->build('', '', '', 'en'));
  }

  /**
   * A zero on a non-free model is never printed as a price.
   */
  public function testZeroIsNeverPrinted(): void {
    $this->assertSame([], (new ServicePrice())->build('0', 'USD', 'fixed', 'en'));
    $this->assertSame([], (new ServicePrice())->build('0', 'USD', '', 'en'));
  }

  /**
   * The number follows the page language.
   */
  public function testNumberFollowsTheLanguage(): void {
    $result = (new ServicePrice())->build('4800', 'EUR', 'fixed', 'de');
    $this->assertSame('4.800', $result['number']);
    $this->assertSame('4800', $result['raw']);
  }

}
