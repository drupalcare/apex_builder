<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The shared Sections field is on the types that carry it, and updates cleanly.
 *
 * One test for every type that carries `apex_sections`: a type is added by
 * adding its row to sectionsBundles(), nothing else. For each type it proves
 * the field exists, the default form and default view display show it, every
 * other view display hides it, and the module's post-update restores all of
 * that on a site that lacks it and changes nothing on a second run.
 *
 * Needs checking: not run during the build (owner rule, tests run at release).
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class SectionsFieldTest extends KernelTestBase {

  /**
   * The field every type in sectionsBundles() carries.
   */
  private const FIELD = 'apex_sections';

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
    'options',
    'datetime',
    'image',
    'file',
    'link',
    'node',
    'taxonomy',
    'path',
    'field_group',
    'entity_reference_revisions',
    'paragraphs',
    'views',
    'apex',
    'apex_layout',
    'apex_width',
    'apex_responsive_image',
    'apex_builder',
    'apex_builder_article',
    'apex_builder_page',
    'apex_builder_landing_page',
    'apex_builder_event',
    'apex_builder_person',
    'apex_builder_case_study',
    'apex_builder_faq',
    'apex_builder_resource',
    'apex_builder_service',
    'apex_builder_location',
    'apex_builder_announcement',
    'apex_builder_testimonial',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('file');
    $this->installConfig(['image']);
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * The types that carry Sections, as [bundle, module] rows.
   *
   * Add a type here when its batch lands. The landing page is not listed: it
   * owns the original field and has no post-update.
   *
   * @return array<string, array{string, string}>
   *   Bundle and owning module, keyed by bundle.
   */
  public static function sectionsBundles(): array {
    return [
      'apex_announcement' => ['apex_announcement', 'apex_builder_announcement'],
      'apex_article' => ['apex_article', 'apex_builder_article'],
      'apex_case_study' => ['apex_case_study', 'apex_builder_case_study'],
      'apex_event' => ['apex_event', 'apex_builder_event'],
      'apex_location' => ['apex_location', 'apex_builder_location'],
      'apex_page' => ['apex_page', 'apex_builder_page'],
      'apex_person' => ['apex_person', 'apex_builder_person'],
      'apex_resource' => ['apex_resource', 'apex_builder_resource'],
      'apex_service' => ['apex_service', 'apex_builder_service'],
    ];
  }

  /**
   * A fresh install shows Sections on the forms and pages, hides it in lists.
   */
  #[DataProvider('sectionsBundles')]
  public function testFreshInstallShowsSections(string $bundle): void {
    $this->assertNotNull(
      FieldConfig::loadByName('node', $bundle, self::FIELD),
      sprintf('%s has no %s field.', $bundle, self::FIELD)
    );
    $this->assertSame('paragraphs', EntityFormDisplay::load('node.' . $bundle . '.default')?->getComponent(self::FIELD)['type'] ?? NULL);
    $this->assertSame('entity_reference_revisions_entity_view', EntityViewDisplay::load('node.' . $bundle . '.default')?->getComponent(self::FIELD)['type'] ?? NULL);

    $others = $this->otherViewDisplays($bundle);
    $this->assertNotEmpty($others, sprintf('%s ships no card, row or compact display to check.', $bundle));
    foreach ($others as $display) {
      $this->assertNull($display->getComponent(self::FIELD), $display->id() . ' shows Sections.');
      $this->assertTrue($display->get('hidden')[self::FIELD] ?? FALSE, $display->id() . ' does not hide Sections.');
    }
  }

  /**
   * The post-update restores the field and displays, and a second run is a no-op.
   */
  #[DataProvider('sectionsBundles')]
  public function testPostUpdateAddsSectionsAndIsIdempotent(string $bundle, string $module): void {
    // Simulate a site that installed the type before it carried Sections.
    // Deleting the field config also removes its display components.
    FieldConfig::loadByName('node', $bundle, self::FIELD)->delete();
    $this->assertNull(EntityFormDisplay::load('node.' . $bundle . '.default')->getComponent(self::FIELD));
    $this->assertNull(EntityViewDisplay::load('node.' . $bundle . '.default')->getComponent(self::FIELD));

    $this->container->get('module_handler')->loadInclude($module, 'php', $module . '.post_update');
    $function = $module . '_post_update_add_sections';
    $this->assertTrue(function_exists($function), $function . '() is missing.');

    $function();
    $first = $this->snapshot($bundle);
    $this->assertNotNull(FieldConfig::loadByName('node', $bundle, self::FIELD));
    $this->assertNotNull(EntityFormDisplay::load('node.' . $bundle . '.default')->getComponent(self::FIELD));
    $this->assertNotNull(EntityViewDisplay::load('node.' . $bundle . '.default')->getComponent(self::FIELD));
    foreach ($this->otherViewDisplays($bundle) as $display) {
      $this->assertTrue($display->get('hidden')[self::FIELD] ?? FALSE, $display->id() . ' does not hide Sections after the update.');
    }

    $function();
    $this->assertSame($first, $this->snapshot($bundle), 'A second run changed configuration.');
  }

  /**
   * The post-update leaves a placement the site already made alone.
   */
  #[DataProvider('sectionsBundles')]
  public function testPostUpdateKeepsExistingPlacement(string $bundle, string $module): void {
    $display = EntityViewDisplay::load('node.' . $bundle . '.default');
    $component = $display->getComponent(self::FIELD);
    $component['weight'] = 99;
    $display->setComponent(self::FIELD, $component)->save();

    $this->container->get('module_handler')->loadInclude($module, 'php', $module . '.post_update');
    $function = $module . '_post_update_add_sections';
    $function();

    $this->assertSame(99, EntityViewDisplay::load('node.' . $bundle . '.default')->getComponent(self::FIELD)['weight']);
  }

  /**
   * Every view display of the bundle except the default one.
   *
   * @return list<\Drupal\Core\Entity\Entity\EntityViewDisplay>
   *   The card, row, compact and any other display.
   */
  private function otherViewDisplays(string $bundle): array {
    $displays = $this->container->get('entity_type.manager')
      ->getStorage('entity_view_display')
      ->loadByProperties(['targetEntityType' => 'node', 'bundle' => $bundle]);
    return array_values(array_filter(
      $displays,
      static fn ($display): bool => $display->getMode() !== 'default',
    ));
  }

  /**
   * The configuration the post-update touches, for before and after compares.
   *
   * @return array<string, mixed>
   *   Raw config data keyed by config name.
   */
  private function snapshot(string $bundle): array {
    $names = [
      'field.field.node.' . $bundle . '.' . self::FIELD,
      'core.entity_form_display.node.' . $bundle . '.default',
    ];
    foreach (['default', 'card', 'row', 'compact'] as $mode) {
      $names[] = 'core.entity_view_display.node.' . $bundle . '.' . $mode;
    }
    $config = $this->container->get('config.factory');
    $data = [];
    foreach ($names as $name) {
      $data[$name] = $config->get($name)->getRawData();
    }
    return $data;
  }

}
