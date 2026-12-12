<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_event\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the apex_event cross-type references are decoupled from install.
 *
 * The event form display must install with apex_builder_event alone — even
 * though apex_event_location references apex_location (apex_builder_location)
 * and apex_event_organizer / apex_event_speakers reference apex_person
 * (apex_builder_person). The widgets are then attached at runtime, in their
 * field_groups, once the target modules are present. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets and
 * \Drupal\apex_builder_event\Hook\ApexBuilderEventHooks.
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class CrossReferenceDecoupleTest extends KernelTestBase {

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
    'entity_reference_revisions',
    'paragraphs',
    'node',
    'apex',
    'apex_builder',
    'apex_builder_event',
  ];

  /**
   * The event's cross-type fields keyed by their field_group.
   *
   * @var array<string, string>
   */
  private const DECOUPLED_FIELDS = [
    'apex_event_location' => 'group_location',
    'apex_event_organizer' => 'group_people',
    'apex_event_speakers' => 'group_people',
  ];

  /**
   * The expected widget weight for each decoupled field.
   *
   * @var array<string, int>
   */
  private const DECOUPLED_WEIGHTS = [
    'apex_event_location' => 30,
    'apex_event_organizer' => 40,
    'apex_event_speakers' => 41,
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
    // image.style.medium is a hard config dependency of the event form display
    // (image widget preview); filter provides the text formats.
    $this->installConfig(['field', 'filter', 'image', 'node']);
    // Install every enabled module's optional config whose dependencies are
    // met. apex_builder_location and apex_builder_person are deliberately NOT
    // enabled, so their node types and the cross-type fields are absent — the
    // decouple lets the event form display install anyway.
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The event form display installs without the target modules.
   */
  public function testFormDisplayInstallsWithoutTargetModule(): void {
    $display = EntityFormDisplay::load('node.apex_event.default');
    $this->assertNotNull(
      $display,
      'Event form display installs without the target modules.',
    );

    // Configured widgets are present — not the empty default fallback.
    $this->assertNotNull($display->getComponent('apex_summary'));
    $this->assertNotNull($display->getComponent('apex_body'));

    // No target node type installed, and each cross-type widget is NOT baked
    // into the stored display but its group placement is preserved.
    $groups = $display->getThirdPartySettings('field_group');
    foreach (self::DECOUPLED_FIELDS as $field => $group) {
      $this->assertNull(
        $display->getComponent($field),
        sprintf('%s widget is not stored in the display.', $field),
      );
      $this->assertNull(
        FieldConfig::loadByName('node', 'apex_event', $field),
        sprintf('%s field instance is absent.', $field),
      );
      $this->assertContains(
        $field,
        $groups[$group]['children'],
        sprintf('%s stays in %s children.', $field, $group),
      );
    }
  }

  /**
   * Installing the targets attaches the event widgets at runtime.
   */
  public function testWidgetsAttachWhenTargetModulesInstalled(): void {
    $this->container->get('module_installer')
      ->install(['apex_builder_location', 'apex_builder_person']);

    // The optional-config rescan on install creates the target node types and
    // the cross-type field instances on the event bundle.
    $stored = EntityFormDisplay::load('node.apex_event.default');
    foreach (array_keys(self::DECOUPLED_FIELDS) as $field) {
      $this->assertNotNull(
        FieldConfig::loadByName('node', 'apex_event', $field),
        sprintf('%s field instance now exists.', $field),
      );
      // The stored display still omits the component (no config dependency).
      $this->assertNull(
        $stored->getComponent($field),
        sprintf('%s stays out of stored config.', $field),
      );
    }

    // collectRenderDisplay fires hook_entity_form_display_alter, which attaches
    // each widget with its original settings.
    $node = Node::create(['type' => 'apex_event', 'title' => 'Test']);
    $render = EntityFormDisplay::collectRenderDisplay($node, 'default');
    foreach (self::DECOUPLED_WEIGHTS as $field => $weight) {
      $component = $render->getComponent($field);
      $this->assertIsArray(
        $component,
        sprintf('%s widget attaches at runtime.', $field),
      );
      $this->assertSame('entity_reference_autocomplete', $component['type']);
      $this->assertSame($weight, $component['weight']);
    }
  }

}
