<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Kernel;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins that a listing's category select offers only terms it can show.
 *
 * Covers ApexBuilderCategoryFilterHooks: a term only another bundle uses, or
 * only an unpublished node carries, is not offered; a term the visitor already
 * requested is kept; a view with no bundle filter is left alone.
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class CategoryFilterOptionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'taxonomy',
    'views',
    'apex_builder',
  ];

  /**
   * Term ids by name.
   *
   * @var array<string, int>
   */
  private array $tids = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node', 'filter', 'views']);
    // Anonymous visitors may view published content.
    $this->setUpCurrentUser([], ['access content']);

    Vocabulary::create(['vid' => 'apex_tx_category', 'name' => 'Category'])->save();
    FieldStorageConfig::create([
      'field_name' => 'apex_category',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'cardinality' => FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED,
      'settings' => ['target_type' => 'taxonomy_term'],
    ])->save();
    foreach (['apex_resource', 'apex_service'] as $bundle) {
      NodeType::create(['type' => $bundle, 'name' => $bundle])->save();
      FieldConfig::create([
        'field_name' => 'apex_category',
        'entity_type' => 'node',
        'bundle' => $bundle,
        'settings' => ['handler_settings' => ['target_bundles' => ['apex_tx_category' => 'apex_tx_category']]],
      ])->save();
    }
    foreach (['used', 'other_type', 'unpublished_only', 'unused'] as $name) {
      $term = Term::create(['vid' => 'apex_tx_category', 'name' => $name]);
      $term->save();
      $this->tids[$name] = (int) $term->id();
    }
    $this->node('apex_resource', 'used', TRUE);
    $this->node('apex_service', 'other_type', TRUE);
    $this->node('apex_resource', 'unpublished_only', FALSE);
  }

  /**
   * Only the terms published resources reference are offered.
   */
  public function testOptionsAreTrimmedToUsedTerms(): void {
    $options = $this->categoryOptions(['apex_resource' => 'apex_resource']);
    $this->assertArrayHasKey('All', $options);
    $this->assertArrayHasKey($this->tids['used'], $options);
    $this->assertArrayNotHasKey($this->tids['other_type'], $options);
    $this->assertArrayNotHasKey($this->tids['unpublished_only'], $options);
    $this->assertArrayNotHasKey($this->tids['unused'], $options);
  }

  /**
   * A requested term stays, so an old link is not refused.
   */
  public function testRequestedTermIsKept(): void {
    $options = $this->categoryOptions(['apex_resource' => 'apex_resource'], ['category' => (string) $this->tids['other_type']]);
    $this->assertArrayHasKey($this->tids['other_type'], $options);
    $this->assertArrayNotHasKey($this->tids['unused'], $options);
  }

  /**
   * A view that does not limit bundles keeps every term.
   */
  public function testViewWithoutBundleFilterIsLeftAlone(): void {
    $options = $this->categoryOptions(NULL);
    $this->assertArrayHasKey($this->tids['unused'], $options);
    $this->assertArrayHasKey($this->tids['other_type'], $options);
  }

  /**
   * Creates a node of a bundle in one category.
   */
  private function node(string $bundle, string $term, bool $published): void {
    Node::create([
      'type' => $bundle,
      'title' => $bundle . ' ' . $term,
      'status' => (int) $published,
      'apex_category' => $this->tids[$term],
    ])->save();
  }

  /**
   * Builds a listing view and returns its category select options.
   *
   * @param array<string, string>|null $bundles
   *   The bundle filter value, or NULL for no bundle filter.
   * @param array<string, string> $input
   *   Exposed input.
   *
   * @return array<int|string, mixed>
   *   The select's options.
   */
  private function categoryOptions(?array $bundles, array $input = []): array {
    $filters = [
      'status' => [
        'id' => 'status',
        'table' => 'node_field_data',
        'field' => 'status',
        'entity_type' => 'node',
        'entity_field' => 'status',
        'plugin_id' => 'boolean',
        'value' => '1',
      ],
      'category' => [
        'id' => 'category',
        'table' => 'node__apex_category',
        'field' => 'apex_category_target_id',
        'plugin_id' => 'taxonomy_index_tid',
        'operator' => 'or',
        'value' => [],
        'exposed' => TRUE,
        'expose' => [
          'operator_id' => 'category_op',
          'label' => 'Category',
          'identifier' => 'category',
          'multiple' => FALSE,
          'required' => FALSE,
          'reduce' => FALSE,
        ],
        'vid' => 'apex_tx_category',
        'type' => 'select',
        'hierarchy' => FALSE,
        'limit' => TRUE,
      ],
    ];
    if ($bundles !== NULL) {
      $filters['type'] = [
        'id' => 'type',
        'table' => 'node_field_data',
        'field' => 'type',
        'entity_type' => 'node',
        'entity_field' => 'type',
        'plugin_id' => 'bundle',
        'operator' => 'in',
        'value' => $bundles,
      ];
    }
    $id = 'apex_test_listing_' . ($bundles === NULL ? 'all' : 'bundle');
    View::create([
      'id' => $id,
      'base_table' => 'node_field_data',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_options' => [
            'exposed_form' => ['type' => 'basic'],
            'filters' => $filters,
            'fields' => [
              'title' => [
                'id' => 'title',
                'table' => 'node_field_data',
                'field' => 'title',
                'plugin_id' => 'field',
              ],
            ],
          ],
        ],
      ],
    ])->save();

    $view = Views::getView($id);
    $view->setDisplay('default');
    $view->setExposedInput($input);
    $view->build();
    $this->assertArrayHasKey('category', $view->exposed_widgets);
    return $view->exposed_widgets['category']['#options'];
  }

}
