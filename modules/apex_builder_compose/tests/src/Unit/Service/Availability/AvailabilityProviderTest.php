<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Availability;

use Drupal\apex_builder_compose\Service\Availability\AvailabilityProvider;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * What Compose offers an editor, and what it deliberately leaves out.
 *
 * The provider decides the roster in the Compose availability panel; a silent
 * change shows the wrong list without breaking anything.
 *
 * Pinned:
 *
 * 1. Only modules in the Paragraphs Bundles package are offered (package
 *    membership is the filter, not a name prefix).
 * 2. The framework module `paragraphs_bundles` is excluded: it is a dependency,
 *    not a bundle an editor can place.
 * 3. `enabled` reports what `ModuleHandlerInterface` says.
 * 4. The list is sorted by label, case-insensitively.
 *
 * Two notions of "installed" sit over the same registry, deliberately.
 * `VvjPatternProvider::$installed` asks whether the Views style plugin is
 * defined, because `ViewSpecValidator` uses it to decide whether a pattern can
 * be built. `AvailabilityProvider::vvjPatterns()` asks whether the module
 * exists ("what could you install"). Aligning one to the other would change
 * the validator's guard without anything failing.
 */
#[Group('apex_builder')]
final class AvailabilityProviderTest extends TestCase {

  /**
   * Only Paragraphs Bundles modules are offered, and never the framework.
   */
  public function testOffersOnlyBundleModulesAndNeverTheFramework(): void {
    $provider = $this->provider([
      'pb_alert' => ['package' => 'Paragraphs Bundles', 'name' => 'Alert'],
      'pb_hero' => ['package' => 'Paragraphs Bundles', 'name' => 'Hero'],
      'paragraphs_bundles' => ['package' => 'Paragraphs Bundles', 'name' => 'Framework'],
      'apex_menu' => ['package' => 'APEX', 'name' => 'APEX Menu'],
      'node' => ['package' => 'Core', 'name' => 'Node'],
    ], enabled: ['pb_alert']);

    $names = array_map(
      static fn ($m): string => $m->machineName,
      $provider->paragraphBundleModules(),
    );

    $this->assertContains('pb_alert', $names);
    $this->assertContains('pb_hero', $names);
    $this->assertNotContains(
      'paragraphs_bundles',
      $names,
      'The framework module was offered as a placeable bundle. It is the '
      . 'library the bundles depend on, so offering it invites installing a '
      . 'dependency as though it were a feature.',
    );
    $this->assertNotContains(
      'apex_menu',
      $names,
      'A module outside the Paragraphs Bundles package was offered. The '
      . 'filter is package membership, and widening it would put unrelated '
      . 'modules in the editor panel.',
    );
    $this->assertNotContains('node', $names);
  }

  /**
   * The enabled flag reports what the module handler actually says.
   */
  public function testEnabledReflectsTheModuleHandler(): void {
    $provider = $this->provider([
      'pb_alert' => ['package' => 'Paragraphs Bundles', 'name' => 'Alert'],
      'pb_hero' => ['package' => 'Paragraphs Bundles', 'name' => 'Hero'],
    ], enabled: ['pb_alert']);

    $byName = [];
    foreach ($provider->paragraphBundleModules() as $module) {
      $byName[$module->machineName] = $module->enabled;
    }

    $this->assertTrue($byName['pb_alert']);
    $this->assertFalse(
      $byName['pb_hero'],
      'A module the handler reports as absent was marked enabled, so the '
      . 'panel would tell an editor a bundle is available when it is not.',
    );
  }

  /**
   * The roster is sorted by label, case-insensitively.
   */
  public function testSortedByLabelIgnoringCase(): void {
    $provider = $this->provider([
      'pb_z' => ['package' => 'Paragraphs Bundles', 'name' => 'apple'],
      'pb_a' => ['package' => 'Paragraphs Bundles', 'name' => 'Banana'],
      'pb_m' => ['package' => 'Paragraphs Bundles', 'name' => 'Cherry'],
    ], enabled: []);

    $labels = array_map(
      static fn ($m): string => $m->label,
      $provider->paragraphBundleModules(),
    );

    $this->assertSame(
      ['apple', 'Banana', 'Cherry'],
      $labels,
      'The roster is not sorted case-insensitively by label. A case-sensitive '
      . 'sort puts every lowercase label after every uppercase one, which '
      . 'splits the panel into two alphabets.',
    );
  }

  /**
   * A module with no explicit name falls back to its machine name.
   */
  public function testMissingLabelFallsBackToMachineName(): void {
    $provider = $this->provider([
      'pb_nameless' => ['package' => 'Paragraphs Bundles'],
    ], enabled: []);

    $modules = $provider->paragraphBundleModules();

    $this->assertCount(1, $modules);
    $this->assertSame('pb_nameless', $modules[0]->label);
    $this->assertSame('', $modules[0]->description);
  }

  /**
   * Builds a provider over a fake module list.
   *
   * @param array<string, array<string, string>> $modules
   *   Module info keyed by machine name.
   * @param list<string> $enabled
   *   The machine names the module handler reports as enabled.
   *
   * @return \Drupal\apex_builder_compose\Service\Availability\AvailabilityProvider
   *   The provider.
   */
  private function provider(array $modules, array $enabled): AvailabilityProvider {
    $extensions = [];
    foreach ($modules as $name => $info) {
      $extension = $this->createMock(Extension::class);
      $extension->info = $info;
      $extensions[$name] = $extension;
    }

    $list = $this->createMock(ModuleExtensionList::class);
    $list->method('getList')->willReturn($extensions);

    $handler = $this->createMock(ModuleHandlerInterface::class);
    $handler->method('moduleExists')->willReturnCallback(
      static fn (string $name): bool => in_array($name, $enabled, TRUE),
    );

    // paragraphBundleModules() never touches the path resolver; vvjPatterns()
    // does, and is covered by VvjPatternProviderTest over the same registry.
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')->willReturn(sys_get_temp_dir() . '/apex_no_such_module');

    return new AvailabilityProvider($list, $handler, $resolver);
  }

}
