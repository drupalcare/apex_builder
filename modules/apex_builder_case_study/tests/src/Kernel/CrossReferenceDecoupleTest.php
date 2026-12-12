<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_case_study\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the case study cross-type references are decoupled from install.
 *
 * The case study form display must install with apex_builder_case_study alone —
 * even though apex_author references apex_person (apex_builder_person),
 * apex_case_study_services references apex_service (apex_builder_service), and
 * apex_case_study_testimonial references apex_testimonial
 * (apex_builder_testimonial). Each widget is then attached at runtime, in its
 * field_group, once the target module is present. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets and
 * \Drupal\apex_builder_case_study\Hook\ApexBuilderCaseStudyHooks.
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
    'apex_builder_case_study',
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
    // image.style.medium is a hard config dependency of the case study form
    // display (image widget preview); filter provides the text formats.
    $this->installConfig(['field', 'filter', 'image', 'node']);
    // Install every enabled module's optional config whose dependencies are
    // met. The three target modules are deliberately NOT enabled, so their
    // node types and the cross-type fields are absent — the decouple lets the
    // case study form display install anyway.
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The case study form display installs without the target modules.
   */
  public function testFormDisplayInstallsWithoutTargetModule(): void {
    $display = EntityFormDisplay::load('node.apex_case_study.default');
    $this->assertNotNull(
      $display,
      'Case study form display installs without the target modules.',
    );

    // Configured widgets are present — not the empty default fallback.
    $this->assertNotNull($display->getComponent('apex_summary'));
    $this->assertNotNull($display->getComponent('apex_body'));
    $this->assertNotNull($display->getComponent('apex_featured_image'));

    // The cross-type widgets are NOT baked into the stored display, each stays
    // in its field_group children, and no target field ever installed.
    $decoupled = [
      'apex_author' => 'group_publishing',
      'apex_case_study_services' => 'group_related',
      'apex_case_study_testimonial' => 'group_related',
    ];
    $groups = $display->getThirdPartySettings('field_group');
    foreach ($decoupled as $field => $group) {
      $this->assertNull(
        $display->getComponent($field),
        sprintf('%s widget is not baked into the stored display.', $field),
      );
      $this->assertNull(
        FieldConfig::loadByName('node', 'apex_case_study', $field),
        sprintf('%s field is absent without its target module.', $field),
      );
      $this->assertContains(
        $field,
        $groups[$group]['children'],
        sprintf('%s stays in its field_group children.', $field),
      );
    }
  }

  /**
   * Installing the target modules attaches the widgets at runtime.
   */
  public function testWidgetsAttachWhenTargetModulesInstalled(): void {
    $this->container->get('module_installer')->install([
      'apex_builder_person',
      'apex_builder_service',
      'apex_builder_testimonial',
    ]);

    // The optional-config rescan on install creates the target node types and
    // the cross-type field instances on the case study bundle.
    $expected = [
      'apex_author' => 60,
      'apex_case_study_services' => 30,
      'apex_case_study_testimonial' => 31,
    ];
    foreach (array_keys($expected) as $field) {
      $this->assertNotNull(
        FieldConfig::loadByName('node', 'apex_case_study', $field),
        sprintf('%s field instance exists after install.', $field),
      );
    }

    // The stored display still omits the components (no config dependency)...
    $stored = EntityFormDisplay::load('node.apex_case_study.default');
    foreach (array_keys($expected) as $field) {
      $this->assertNull(
        $stored->getComponent($field),
        sprintf('%s stays out of the stored display.', $field),
      );
    }

    // ...but collectRenderDisplay fires hook_entity_form_display_alter, which
    // attaches each widget with its original settings.
    $node = Node::create(['type' => 'apex_case_study', 'title' => 'Test']);
    $render = EntityFormDisplay::collectRenderDisplay($node, 'default');
    foreach ($expected as $field => $weight) {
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
