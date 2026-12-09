<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_service\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the apex_service_price formatter prints what ServicePrice decides.
 *
 * A Views listing built from fields printed the raw stored price ("14,000"),
 * without its currency or pricing model, while the service page printed it
 * through ServicePrice. The formatter makes the field print the same words.
 *
 * @see \Drupal\apex_builder_service\Plugin\Field\FieldFormatter\ServicePriceFormatter
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class ServicePriceFormatterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'link',
    'image',
    'datetime',
    'options',
    'file',
    'taxonomy',
    'path',
    'path_alias',
    'field_group',
    'node',
    'apex',
    'apex_builder',
    'apex_builder_service',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('file');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'filter', 'image', 'node']);
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The cases: stored price, currency, model, then the words that must print.
   *
   * @return array<string, array{string, string, string, list<string>, list<string>}>
   *   Price, currency, model, expected fragments, forbidden fragments.
   */
  public static function cases(): array {
    return [
      'fixed number' => ['14,000', 'USD', 'fixed', ['14,000 USD'], ['From', 'Fixed price']],
      'monthly number' => ['4,000', 'USD', 'monthly', ['From', '4,000 USD', '/ month'], []],
      'custom quote text' => [
        'Quoted per engagement',
        'USD',
        'custom_quote',
        ['Custom quote'],
        ['Quoted per engagement'],
      ],
      'free' => ['0', 'USD', 'free', ['Free'], ['USD']],
      'text without model' => ['On request', '', '', ['On request'], []],
    ];
  }

  /**
   * The formatter prints ServicePrice's words, never the raw stored string.
   *
   * @param string $price
   *   The stored starting price.
   * @param string $currency
   *   The stored currency code.
   * @param string $model
   *   The stored pricing model key.
   * @param list<string> $expected
   *   Fragments the output must contain.
   * @param list<string> $forbidden
   *   Fragments the output must not contain.
   */
  #[DataProvider('cases')]
  public function testFormatterPrintsServicePrice(string $price, string $currency, string $model, array $expected, array $forbidden): void {
    $node = Node::create([
      'type' => 'apex_service',
      'title' => 'Service',
      'apex_service_starting_price' => $price,
      'apex_service_currency' => $currency,
      'apex_service_pricing_model' => $model === '' ? NULL : $model,
    ]);
    $build = $node->get('apex_service_starting_price')->view([
      'type' => 'apex_service_price',
      'label' => 'hidden',
    ]);
    $output = (string) $this->container->get('renderer')->renderInIsolation($build);
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($output)));

    foreach ($expected as $fragment) {
      $this->assertStringContainsString($fragment, $text);
    }
    foreach ($forbidden as $fragment) {
      $this->assertStringNotContainsString($fragment, $text);
    }
  }

  /**
   * An empty price with no model prints nothing (no empty markup).
   */
  public function testEmptyPricePrintsNothing(): void {
    $node = Node::create(['type' => 'apex_service', 'title' => 'Service']);
    $build = $node->get('apex_service_starting_price')->view(['type' => 'apex_service_price']);
    $output = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertSame('', trim($output));
  }

}
