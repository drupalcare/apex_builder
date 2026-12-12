<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_resource\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the apex_author cross-type reference is decoupled from install.
 *
 * The resource form display must install with apex_builder_resource alone —
 * even though apex_author references apex_person (apex_builder_person). The
 * widget is then attached at runtime, in its field_group, once
 * apex_builder_person is present. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets and
 * \Drupal\apex_builder_resource\Hook\ApexBuilderResourceHooks.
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
    'apex_builder_resource',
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
    // image.style.medium is a hard config dependency of the resource form
    // display (image widget preview); filter provides the text formats.
    $this->installConfig(['field', 'filter', 'image', 'node']);
    // Install every enabled module's optional config whose dependencies are
    // met. apex_builder_person is deliberately NOT enabled, so node.type
    // .apex_person and the apex_author field are absent — the decouple lets the
    // resource form display install anyway.
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The resource form display installs without apex_builder_person.
   */
  public function testFormDisplayInstallsWithoutTargetModule(): void {
    $display = EntityFormDisplay::load('node.apex_resource.default');
    $this->assertNotNull(
      $display,
      'Resource form display installs without apex_builder_person.',
    );

    // Configured widgets are present — not the empty default fallback.
    $this->assertNotNull($display->getComponent('apex_summary'));
    $this->assertNotNull($display->getComponent('apex_body'));

    // The cross-type author widget is NOT baked into the stored display, and
    // the target type / field never installed.
    $this->assertNull($display->getComponent('apex_author'));
    $this->assertNull(
      $this->container->get('entity_type.manager')
        ->getStorage('node_type')->load('apex_person'),
    );
    $this->assertNull(
      FieldConfig::loadByName('node', 'apex_resource', 'apex_author'),
    );

    // Group placement is preserved in stored config, ready for the attach.
    $groups = $display->getThirdPartySettings('field_group');
    $this->assertContains(
      'apex_author',
      $groups['group_publishing']['children'],
    );
  }

  /**
   * Installing apex_builder_person attaches the author widget at runtime.
   */
  public function testAuthorWidgetAttachesWhenTargetModuleInstalled(): void {
    $this->container->get('module_installer')->install(['apex_builder_person']);

    // The optional-config rescan on install creates apex_person and the
    // apex_author field instance on the resource bundle.
    $this->assertNotNull(
      FieldConfig::loadByName('node', 'apex_resource', 'apex_author'),
    );

    // The stored display still omits the component (no config dependency)...
    $stored = EntityFormDisplay::load('node.apex_resource.default');
    $this->assertNull($stored->getComponent('apex_author'));

    // ...but collectRenderDisplay fires hook_entity_form_display_alter, which
    // attaches the widget with its original settings.
    $node = Node::create(['type' => 'apex_resource', 'title' => 'Test']);
    $render = EntityFormDisplay::collectRenderDisplay($node, 'default');
    $author = $render->getComponent('apex_author');
    $this->assertIsArray($author, 'apex_author widget attaches at runtime.');
    $this->assertSame('entity_reference_autocomplete', $author['type']);
    $this->assertSame(40, $author['weight']);
  }

}
