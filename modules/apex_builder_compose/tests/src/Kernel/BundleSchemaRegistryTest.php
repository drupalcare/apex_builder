<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Kernel;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistry;
use Drupal\apex_builder_compose\Service\Registry\FieldClassifier;
use Drupal\apex_builder_compose\Service\Registry\GuidanceProvider;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the registry derives bundle schemas from live paragraph fields.
 *
 * Uses a synthetic paragraph type (one field of each kind) so the test does
 * not depend on the whole paragraphs_bundles install; it exercises the real
 * registry against real, live field definitions.
 */
#[Group('apex_builder_compose')]
#[RunTestsInSeparateProcesses]
final class BundleSchemaRegistryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'link',
    'file',
    'paragraphs',
    'entity_reference_revisions',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('paragraph');

    ParagraphsType::create(['id' => 'demo_section', 'label' => 'Demo section'])->save();
    ParagraphsType::create(['id' => 'demo_empty', 'label' => 'Demo empty'])->save();

    $this->addField('demo_section', 'demo_title', 'string', 'Title');
    $this->addField('demo_section', 'demo_body', 'text_long', 'Body');
    $this->addField('demo_section', 'demo_more', 'link', 'More link');
    $this->addField('demo_section', 'demo_kids', 'entity_reference_revisions', 'Children', [
      'target_type' => 'paragraph',
    ], ['handler_settings' => ['target_bundles' => ['demo_section' => 'demo_section']]]);
    // Styling field — must be excluded from the schema.
    $this->addField('demo_section', 'pb_display_bg', 'string', 'Background');

    // A bundle with only a non-content field is not composable.
    $this->addField('demo_empty', 'demo_flag', 'boolean', 'Flag');
  }

  /**
   * Adds a field to a paragraph bundle.
   *
   * @param string $bundle
   *   The paragraph bundle.
   * @param string $name
   *   The field machine name.
   * @param string $type
   *   The field type.
   * @param string $label
   *   The field label.
   * @param array<string, mixed> $storageSettings
   *   Extra field-storage settings.
   * @param array<string, mixed> $fieldSettings
   *   Extra field-instance settings.
   */
  private function addField(
    string $bundle,
    string $name,
    string $type,
    string $label,
    array $storageSettings = [],
    array $fieldSettings = [],
  ): void {
    FieldStorageConfig::create([
      'entity_type' => 'paragraph',
      'field_name' => $name,
      'type' => $type,
      'settings' => $storageSettings,
    ])->save();
    FieldConfig::create([
      'entity_type' => 'paragraph',
      'field_name' => $name,
      'bundle' => $bundle,
      'label' => $label,
      'settings' => $fieldSettings,
    ])->save();
  }

  /**
   * Builds the registry under test.
   *
   * @return \Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistry
   *   The registry.
   */
  private function registry(): BundleSchemaRegistry {
    return new BundleSchemaRegistry(
      $this->container->get('entity_field.manager'),
      $this->container->get('entity_type.bundle.info'),
      new FieldClassifier(),
      new GuidanceProvider($this->container->get('extension.path.resolver')),
    );
  }

  /**
   * The schema surfaces content fields with the right roles.
   */
  public function testSchemaSurfacesContentFields(): void {
    $schema = $this->registry()->getSchema('demo_section');
    $this->assertNotNull($schema);

    $roles = [];
    foreach ($schema->fields as $field) {
      $roles[$field->name] = $field->role;
    }

    $this->assertSame(FieldRole::Text, $roles['demo_title'] ?? NULL);
    $this->assertSame(FieldRole::Text, $roles['demo_body'] ?? NULL);
    $this->assertSame(FieldRole::Link, $roles['demo_more'] ?? NULL);
    $this->assertSame(FieldRole::Children, $roles['demo_kids'] ?? NULL);
    // Styling fields are excluded.
    $this->assertArrayNotHasKey('pb_display_bg', $roles);
  }

  /**
   * A container field carries its allowed child bundles.
   */
  public function testChildBundlesCaptured(): void {
    $schema = $this->registry()->getSchema('demo_section');
    $this->assertNotNull($schema);

    $kids = NULL;
    foreach ($schema->fields as $field) {
      if ($field->name === 'demo_kids') {
        $kids = $field;
      }
    }
    $this->assertNotNull($kids);
    $this->assertSame(['demo_section'], $kids->childBundles);
  }

  /**
   * A bundle with no fillable or container field is not offered.
   */
  public function testNonComposableBundleIsNull(): void {
    $this->assertNull($this->registry()->getSchema('demo_empty'));
    // getExposedSchemas includes the composable one and excludes the empty one.
    $exposed = $this->registry()->getExposedSchemas();
    $this->assertArrayHasKey('demo_section', $exposed);
    $this->assertArrayNotHasKey('demo_empty', $exposed);
  }

}
