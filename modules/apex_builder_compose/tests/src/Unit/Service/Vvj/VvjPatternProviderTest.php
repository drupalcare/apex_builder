<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Vvj;

use Drupal\apex_builder_compose\Service\Vvj\VvjPatternProvider;
use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ExtensionPathResolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The `installed` flag reflects real plugin state; it is the allowlist.
 *
 * `ViewSpecValidator` is the seam between a language model's JSON and code
 * that creates Views blocks; its strongest guard is
 * `$pattern === NULL || !$pattern->installed`, which is only as good as the
 * flag it reads. If `installed` reported TRUE for a missing style plugin, a
 * non-existent pattern would reach `ViewBlockFactory`.
 *
 * Pinned:
 *
 * 1. `installed` is TRUE only when the style id is non-empty AND the plugin
 *    manager has that definition.
 * 2. A pattern with no style id is never installed; an empty string must not
 *    reach `hasDefinition()`.
 * 3. With no plugin manager (Views uninstalled; the constructor takes
 *    `?PluginManagerInterface`), nothing is installed. The `?->` is
 *    load-bearing.
 * 4. `get()` returns NULL for an unknown id, because `ViewSpecValidator` tests
 *    for NULL before `->installed`.
 * 5. A missing registry file yields an empty roster, not an exception.
 *
 * The fixture is a temporary directory behind a mocked path resolver, so this
 * stays a Unit test independent of the shipped `vvj-patterns.yml`.
 */
#[Group('apex_builder')]
final class VvjPatternProviderTest extends TestCase {

  /**
   * The temporary module directory holding the fixture registry.
   */
  private string $moduleDir;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->moduleDir = sys_get_temp_dir() . '/apex_vvj_' . uniqid();
    mkdir($this->moduleDir . '/data', 0777, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $file = $this->moduleDir . '/data/vvj-patterns.yml';
    if (is_file($file)) {
      unlink($file);
    }
    if (is_dir($this->moduleDir . '/data')) {
      rmdir($this->moduleDir . '/data');
    }
    if (is_dir($this->moduleDir)) {
      rmdir($this->moduleDir);
    }
    parent::tearDown();
  }

  /**
   * Only a style the plugin manager really has is reported as installed.
   */
  public function testInstalledReflectsRealPluginState(): void {
    $this->writeRegistry(<<<'YML'
    vvja:
      label: Accordion
      purpose: Collapsible sections
      style: vvja_accordion
    vvjz:
      label: Absent
      purpose: Not installed here
      style: vvjz_missing
    YML);

    $patterns = $this->provider(['vvja_accordion'])->all();

    $this->assertTrue(
      $patterns['vvja']->installed,
      'A pattern whose style plugin IS defined was reported as not installed, '
      . 'so Compose would refuse a pattern the site actually has.',
    );
    $this->assertFalse(
      $patterns['vvjz']->installed,
      'A pattern whose style plugin is ABSENT was reported as installed. '
      . 'ViewSpecValidator trusts this flag as its allowlist, so a false TRUE '
      . 'here lets a non-existent pattern through the one guard that exists '
      . 'to stop it.',
    );
    $this->assertSame(['vvja'], array_keys($this->provider(['vvja_accordion'])->installed()));
  }

  /**
   * A pattern declaring no style id is never installed.
   */
  public function testEmptyStyleIdIsNeverInstalled(): void {
    $this->writeRegistry(<<<'YML'
    vvjnone:
      label: No style
      purpose: Declares no style plugin
    YML);

    // The manager would say TRUE for anything; the empty-string check must
    // short-circuit before it is ever consulted.
    $provider = $this->provider([], TRUE);

    $this->assertFalse(
      $provider->all()['vvjnone']->installed,
      'A pattern with no style id was reported as installed. An empty string '
      . 'must never reach hasDefinition(), and must never count as present.',
    );
  }

  /**
   * With Views uninstalled there is no plugin manager, so nothing is installed.
   */
  public function testNoPluginManagerMeansNothingIsInstalled(): void {
    $this->writeRegistry(<<<'YML'
    vvja:
      label: Accordion
      purpose: Collapsible sections
      style: vvja_accordion
    YML);

    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')->willReturn($this->moduleDir);
    $provider = new VvjPatternProvider($resolver, NULL);

    $this->assertFalse(
      $provider->all()['vvja']->installed,
      'Something was reported as installed with no plugin manager present. '
      . 'The nullsafe call in the provider is load-bearing: with Views '
      . 'uninstalled there is nothing to ask, so the answer is no.',
    );
    $this->assertSame([], $provider->installed());
  }

  /**
   * Unknown ids resolve to NULL from get(), never to a stub.
   */
  public function testUnknownIdReturnsNull(): void {
    $this->writeRegistry(<<<'YML'
    vvja:
      label: Accordion
      purpose: Collapsible sections
      style: vvja_accordion
    YML);

    $provider = $this->provider(['vvja_accordion']);

    $this->assertNotNull($provider->get('vvja'), 'The control: a known id resolves.');
    $this->assertNull(
      $provider->get('made_up'),
      'An unknown pattern id returned something. ViewSpecValidator checks the '
      . 'result against NULL before reading ->installed, so a stub here would '
      . 'be read as a pattern.',
    );
  }

  /**
   * A missing registry file yields an empty roster, not an exception.
   */
  public function testMissingRegistryYieldsEmptyRoster(): void {
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')->willReturn($this->moduleDir);

    $this->assertSame([], (new VvjPatternProvider($resolver, NULL))->all());
  }

  /**
   * An unresolvable module path yields an empty roster, not an exception.
   */
  public function testUnknownExtensionYieldsEmptyRoster(): void {
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')
      ->willThrowException(new UnknownExtensionException('gone'));

    $this->assertSame([], (new VvjPatternProvider($resolver, NULL))->all());
  }

  /**
   * Writes the fixture registry.
   *
   * @param string $yaml
   *   The registry contents.
   */
  private function writeRegistry(string $yaml): void {
    // The heredocs above are indented for readability; strip that indent so
    // the YAML parses as top-level keys.
    $flat = preg_replace('/^    /m', '', $yaml) ?? $yaml;
    file_put_contents($this->moduleDir . '/data/vvj-patterns.yml', $flat);
  }

  /**
   * Builds a provider whose plugin manager knows the given style ids.
   *
   * @param list<string> $definedStyles
   *   The style ids the manager reports as defined.
   * @param bool $acceptAnything
   *   When TRUE the manager returns TRUE for every id, which is how the
   *   empty-style-id case proves the short-circuit runs first.
   *
   * @return \Drupal\apex_builder_compose\Service\Vvj\VvjPatternProvider
   *   The provider.
   */
  private function provider(array $definedStyles, bool $acceptAnything = FALSE): VvjPatternProvider {
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')->willReturn($this->moduleDir);

    $manager = $this->createMock(PluginManagerInterface::class);
    $manager->method('hasDefinition')->willReturnCallback(
      static fn (string $id): bool => $acceptAnything || in_array($id, $definedStyles, TRUE),
    );

    return new VvjPatternProvider($resolver, $manager);
  }

}
