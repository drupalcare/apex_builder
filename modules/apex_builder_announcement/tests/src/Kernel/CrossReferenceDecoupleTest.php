<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_announcement\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the apex_announcement cross-type references decouple from install.
 *
 * The announcement form display must install with apex_builder_announcement
 * alone — even though apex_author and apex_announcement_contact both reference
 * apex_person (apex_builder_person). The widgets are then attached at runtime,
 * in their field_groups, once the target module is present. See
 * \Drupal\apex_builder\Helper\CrossReferenceFieldWidgets and
 * \Drupal\apex_builder_announcement\Hook\ApexBuilderAnnouncementHooks.
 *
 * The removed apex_announcement_related field must stay gone: related content
 * is a taxonomy-driven block, not a per-node curator's list.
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
    'apex_builder_announcement',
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
    // image.style.medium is a config dependency of the announcement form
    // display (image widget preview); filter provides the text formats.
    $this->installConfig(['field', 'filter', 'image', 'node']);
    // apex_builder_person is deliberately not enabled, so the cross-type
    // fields are absent and the form display must install anyway.
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The announcement form display installs without the target modules.
   */
  public function testFormDisplayInstallsWithoutTargetModule(): void {
    $display = EntityFormDisplay::load('node.apex_announcement.default');
    $this->assertNotNull(
      $display,
      'Announcement form display installs without the target modules.',
    );

    // Configured widgets are present — not the empty default fallback.
    $this->assertNotNull($display->getComponent('apex_summary'));
    $this->assertNotNull($display->getComponent('apex_body'));

    // The cross-type widgets are NOT baked into the stored display, and their
    // field instances never installed.
    $this->assertNull($display->getComponent('apex_announcement_contact'));
    $this->assertNull($display->getComponent('apex_author'));
    $this->assertNull(
      FieldConfig::loadByName(
        'node',
        'apex_announcement',
        'apex_announcement_contact',
      ),
    );
    $this->assertNull(
      FieldConfig::loadByName('node', 'apex_announcement', 'apex_author'),
    );

    // The related field is gone for good; this goes red if a config
    // re-export restores it.
    $this->assertNull(
      FieldConfig::loadByName(
        'node',
        'apex_announcement',
        'apex_announcement_related',
      ),
    );

    // Group placement is preserved in stored config, ready for the attach.
    $groups = $display->getThirdPartySettings('field_group');
    $this->assertContains(
      'apex_announcement_contact',
      $groups['group_related']['children'],
    );
    $this->assertNotContains(
      'apex_announcement_related',
      $groups['group_related']['children'],
    );
    $this->assertContains(
      'apex_author',
      $groups['group_publishing']['children'],
    );
  }

  /**
   * Installing the target modules attaches the widgets at runtime.
   */
  public function testWidgetsAttachWhenTargetModulesInstalled(): void {
    $this->container->get('module_installer')->install(['apex_builder_person']);

    // The optional-config rescan on install creates the cross-type field
    // instances on the announcement bundle.
    $this->assertNotNull(
      FieldConfig::loadByName(
        'node',
        'apex_announcement',
        'apex_announcement_contact',
      ),
    );
    $this->assertNotNull(
      FieldConfig::loadByName('node', 'apex_announcement', 'apex_author'),
    );

    // The stored display still omits the components (no config dependency)...
    $stored = EntityFormDisplay::load('node.apex_announcement.default');
    $this->assertNull($stored->getComponent('apex_announcement_contact'));
    $this->assertNull($stored->getComponent('apex_author'));

    // ...but collectRenderDisplay fires hook_entity_form_display_alter, which
    // attaches the widgets with their original settings.
    $node = Node::create(['type' => 'apex_announcement', 'title' => 'Test']);
    $render = EntityFormDisplay::collectRenderDisplay($node, 'default');

    $contact = $render->getComponent('apex_announcement_contact');
    $this->assertIsArray(
      $contact,
      'apex_announcement_contact widget attaches at runtime.',
    );
    $this->assertSame('entity_reference_autocomplete', $contact['type']);
    $this->assertSame(20, $contact['weight']);

    $author = $render->getComponent('apex_author');
    $this->assertIsArray($author, 'apex_author widget attaches at runtime.');
    $this->assertSame('entity_reference_autocomplete', $author['type']);
    $this->assertSame(60, $author['weight']);

    // The removed field attaches nothing, at runtime or otherwise.
    $this->assertNull($render->getComponent('apex_announcement_related'));
  }

}
