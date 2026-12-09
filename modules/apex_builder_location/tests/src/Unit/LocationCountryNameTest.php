<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_location\Unit;

use Drupal\apex_builder_location\Hook\ApexBuilderLocationCtHooks;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Locale\CountryManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\views\ViewExecutableFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The location prints a country NAME, never the raw stored code.
 */
#[CoversClass(ApexBuilderLocationCtHooks::class)]
#[Group('apex_builder_location')]
final class LocationCountryNameTest extends UnitTestCase {

  /**
   * Cases: stored code, the country list, the printed name.
   *
   * @return array<string, array{string, array<string, string>, string}>
   *   The cases.
   */
  public static function cases(): array {
    $core = ['US' => 'United States', 'GB' => 'United Kingdom'];
    return [
      'known code' => ['US', $core, 'United States'],
      'lower case code' => ['gb', $core, 'United Kingdom'],
      'user-assigned code is not printed' => ['ZZ', $core, ''],
      'site names the code (hook_countries_alter)' => ['ZZ', $core + ['ZZ' => 'Sampleland'], 'Sampleland'],
      'empty' => ['', $core, ''],
    ];
  }

  /**
   * The preprocess sets apex_ct_location.country from the country list.
   *
   * @param string $code
   *   The stored value.
   * @param array<string, string> $list
   *   What CountryManager::getList() returns.
   * @param string $expected
   *   The printed name.
   */
  #[DataProvider('cases')]
  public function testCountryName(string $code, array $list, string $expected): void {
    $countries = $this->createMock(CountryManagerInterface::class);
    $countries->method('getList')->willReturn($list);
    $hooks = new ApexBuilderLocationCtHooks(
      $countries,
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(ViewExecutableFactory::class),
      $this->createMock(ModuleHandlerInterface::class),
    );

    $values = [
      'apex_location_phone' => '',
      'apex_location_address_country' => $code,
    ];
    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn('apex_location');
    $node->method('get')->willReturnCallback(static fn (string $name): object => new class($values[$name] ?? NULL) {

      public function __construct(public ?string $value) {}

      /**
       * No first item: the map link is empty in these cases.
       */
      public function first(): mixed {
        return NULL;
      }

    });

    $variables = [
      'node' => $node,
      'view_mode' => 'card',
      'content' => ['apex_location_address_country' => []],
    ];
    $hooks->preprocessNode($variables);

    $this->assertSame($expected, $variables['apex_ct_location']['country']);
  }

}
