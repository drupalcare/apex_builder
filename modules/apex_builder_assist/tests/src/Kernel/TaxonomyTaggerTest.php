<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Kernel;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_assist\Service\Assist\TaxonomyTagger;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the taxonomy tagger never duplicates and never creates in fixed vocab.
 */
#[Group('apex_builder_assist')]
#[RunTestsInSeparateProcesses]
final class TaxonomyTaggerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'taxonomy', 'node'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    Vocabulary::create(['vid' => 'cats', 'name' => 'Cats'])->save();
    NodeType::create(['type' => 'thing', 'name' => 'Thing'])->save();

    $this->taxonomyField('tags_field', 'tags', TRUE);
    $this->taxonomyField('cat_field', 'cats', FALSE);
  }

  /**
   * Adds a taxonomy reference field to the 'thing' node type.
   *
   * @param string $name
   *   The field machine name.
   * @param string $vocab
   *   The target vocabulary.
   * @param bool $autoCreate
   *   Whether the field auto-creates missing terms.
   */
  private function taxonomyField(string $name, string $vocab, bool $autoCreate): void {
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => $name,
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'taxonomy_term'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'entity_type' => 'node',
      'field_name' => $name,
      'bundle' => 'thing',
      'settings' => [
        'handler' => 'default:taxonomy_term',
        'handler_settings' => [
          'target_bundles' => [$vocab => $vocab],
          'auto_create' => $autoCreate,
        ],
      ],
    ])->save();
  }

  /**
   * Builds the tagger with a gateway stubbed to return fixed suggestions.
   *
   * @param array<string, list<string>> $suggestions
   *   The suggestions the AI "returns".
   *
   * @return \Drupal\apex_builder_assist\Service\Assist\TaxonomyTagger
   *   The tagger under test.
   */
  private function tagger(array $suggestions): TaxonomyTagger {
    $gateway = $this->createMock(AiGatewayInterface::class);
    $gateway->method('completeJson')->willReturn($suggestions);

    return new TaxonomyTagger(
      $gateway,
      $this->container->get('entity_field.manager'),
      $this->container->get('entity_type.manager'),
    );
  }

  /**
   * Counts terms in a vocabulary.
   *
   * @param string $vocab
   *   The vocabulary machine name.
   *
   * @return int
   *   The term count.
   */
  private function termCount(string $vocab): int {
    return count($this->container->get('entity_type.manager')
      ->getStorage('taxonomy_term')->loadByProperties(['vid' => $vocab]));
  }

  /**
   * Auto-create matches existing (dedup) and creates new; fixed matches only.
   */
  public function testResolutionIsSafe(): void {
    $existing = Term::create(['vid' => 'tags', 'name' => 'Existing']);
    $existing->save();
    $alpha = Term::create(['vid' => 'cats', 'name' => 'Alpha']);
    $alpha->save();

    $result = $this->tagger([
      'tags_field' => ['Existing', 'Fresh'],
      'cat_field' => ['Alpha', 'Ghost'],
    ])->tag('thing', 'A brief');

    // Auto-create: matched the existing term and created the new one.
    $this->assertContains((int) $existing->id(), $result['tags_field']);
    $this->assertCount(2, $result['tags_field']);
    $this->assertSame(2, $this->termCount('tags'), 'Existing reused, Fresh created.');

    // Fixed vocabulary: matched Alpha, never created Ghost.
    $this->assertSame([(int) $alpha->id()], $result['cat_field']);
    $this->assertSame(1, $this->termCount('cats'), 'Ghost was not created.');
  }

  /**
   * Re-running the same suggestions creates no duplicates.
   */
  public function testNoDuplicatesOnReRun(): void {
    $suggestions = ['tags_field' => ['Coffee', 'Espresso'], 'cat_field' => []];

    $this->tagger($suggestions)->tag('thing', 'x');
    $afterFirst = $this->termCount('tags');
    $this->tagger($suggestions)->tag('thing', 'x');

    $this->assertSame($afterFirst, $this->termCount('tags'), 'No new terms on re-run.');
    $names = array_map(
      static fn ($t): string => (string) $t->label(),
      $this->container->get('entity_type.manager')->getStorage('taxonomy_term')
        ->loadByProperties(['vid' => 'tags']),
    );
    $this->assertSame($names, array_unique($names), 'No duplicate term names.');
  }

}
