<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_service\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves apex_service_provider is decoupled from install.
 *
 * The service form display must install with apex_builder_service alone —
 * even though apex_service_provider references apex_person
 * (apex_builder_person). The widget is then attached at runtime, in its
 * field_group, once apex_builder_person is present. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets and
 * \Drupal\apex_builder_service\Hook\ApexBuilderServiceHooks.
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
    // image.style.medium is a hard config dependency of the service form
    // display (image widget preview); filter provides the text formats.
    $this->installConfig(['field', 'filter', 'image', 'node']);
    // Install every enabled module's optional config whose dependencies are
    // met. apex_builder_person is deliberately NOT enabled, so node.type
    // .apex_person and the apex_service_provider field are absent — the
    // decouple lets the service form display install anyway.
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The service form display installs without apex_builder_person.
   */
  public function testFormDisplayInstallsWithoutTargetModule(): void {
    $display = EntityFormDisplay::load('node.apex_service.default');
    $this->assertNotNull(
      $display,
      'Service form display installs without apex_builder_person.',
    );

    // Configured widgets are present — not the empty default fallback.
    $this->assertNotNull($display->getComponent('apex_summary'));
    $this->assertNotNull($display->getComponent('apex_body'));
    $this->assertNotNull($display->getComponent('apex_featured_image'));

    // The cross-type provider widget is NOT baked into the stored display, and
    // the target type / field never installed.
    $this->assertNull($display->getComponent('apex_service_provider'));
    $this->assertNull(
      $this->container->get('entity_type.manager')
        ->getStorage('node_type')->load('apex_person'),
    );
    $this->assertNull(
      FieldConfig::loadByName('node', 'apex_service', 'apex_service_provider'),
    );

    // Group placement is preserved in stored config, ready for the attach.
    $groups = $display->getThirdPartySettings('field_group');
    $this->assertContains(
      'apex_service_provider',
      $groups['group_people']['children'],
    );
  }

  /**
   * Installing apex_builder_person attaches the provider widget at runtime.
   */
  public function testProviderWidgetAttachesWhenTargetModuleInstalled(): void {
    $this->container->get('module_installer')->install(['apex_builder_person']);

    // The optional-config rescan on install creates apex_person and the
    // apex_service_provider field instance on the service bundle.
    $this->assertNotNull(
      FieldConfig::loadByName('node', 'apex_service', 'apex_service_provider'),
    );

    // The stored display still omits the component (no config dependency)...
    $stored = EntityFormDisplay::load('node.apex_service.default');
    $this->assertNull($stored->getComponent('apex_service_provider'));

    // ...but collectRenderDisplay fires hook_entity_form_display_alter, which
    // attaches the widget with its original settings.
    $node = Node::create(['type' => 'apex_service', 'title' => 'Test']);
    $render = EntityFormDisplay::collectRenderDisplay($node, 'default');
    $provider = $render->getComponent('apex_service_provider');
    $this->assertIsArray(
      $provider,
      'apex_service_provider widget attaches at runtime.',
    );
    $this->assertSame('entity_reference_autocomplete', $provider['type']);
    $this->assertSame(40, $provider['weight']);
  }

}
