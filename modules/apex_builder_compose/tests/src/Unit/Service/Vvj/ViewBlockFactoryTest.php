<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Vvj;

use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Service\Vvj\ViewBlockFactory;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The View this factory builds is templated, not composed from model output.
 *
 * The service creates a config entity from an editor action gated by an
 * editor-tier permission, not `administer views`. That crossing is safe only
 * while the structure stays fixed and only the selection comes from the model;
 * this test turns the service docblock's argument into something that can go
 * red.
 *
 * Pinned:
 *
 * 1. The id is deterministic, so Build twice reuses one View rather than
 *    accumulating them, and an existing View is never deleted or changed.
 * 2. The id is sanitized: everything outside `[a-z0-9_]` is stripped, which
 *    matters if the validator were ever loosened.
 * 3. Published-only: the `status` filter is `'1'`.
 * 4. Bundle-scoped: the `type` filter names the spec's bundle and nothing else.
 * 5. `access` is `none` deliberately, over already-public published nodes.
 * 6. The count and style come from the validated spec (clamped count, the
 *    installed pattern's style id), not raw model output.
 *
 * Every invariant is a property of the array handed to storage, so a mocked
 * storage makes this a Unit test.
 */
#[Group('apex_builder')]
final class ViewBlockFactoryTest extends TestCase {

  /**
   * The values captured from the storage's create() call.
   *
   * @var array<string, mixed>
   */
  private array $captured = [];

  /**
   * Whether an existing View was deleted or saved again.
   */
  private bool $touched = FALSE;

  /**
   * The same spec yields the same id, and an existing View is reused.
   *
   * This test used to assert that the existing View was deleted and created
   * again. That was the defect: pages asking for the same content type,
   * pattern and count share one View, so a second Build threw away the View
   * the first page shows, with every change a site builder had made to it.
   */
  public function testTheIdIsDeterministicAndAnExistingViewIsReused(): void {
    $created = $this->factory()->create($this->spec('apex_event', 'vvja', 6));
    $this->assertSame('apex_compose_apex_event_vvja_6', $this->captured['id']);
    $this->captured = [];

    $reused = $this->factory(existingDisplays: ['default' => [], 'block_1' => []])
      ->create($this->spec('apex_event', 'vvja', 6));

    $this->assertSame($created, $reused, 'The id is not a pure function of the '
      . 'spec, so building twice would leave two Views behind.');
    $this->assertSame([], $this->captured, 'A second View was created.');
    $this->assertFalse($this->touched, 'The existing View was deleted or saved, '
      . 'so a site builder\'s change to it can be lost.');
  }

  /**
   * An existing View that lost its block display is reported as unusable.
   */
  public function testAnExistingViewWithoutItsBlockDisplayReturnsNull(): void {
    $factory = $this->factory(existingDisplays: ['default' => [], 'page_1' => []]);

    $this->assertNull($factory->create($this->spec('apex_event', 'vvja', 6)));
    $this->assertSame([], $this->captured);
    $this->assertFalse($this->touched);
  }

  /**
   * A disabled View shows nothing, so it is reported as unusable.
   */
  public function testDisabledViewReturnsNull(): void {
    $factory = $this->factory(existingDisplays: ['default' => [], 'block_1' => []], enabled: FALSE);

    $this->assertNull($factory->create($this->spec('apex_event', 'vvja', 6)));
    $this->assertSame([], $this->captured);
    $this->assertFalse($this->touched);
  }

  /**
   * Two content types never meet on one View.
   *
   * The View filters on one type, so a site's own "event" next to
   * "apex_event" would otherwise show the wrong content. Views made before
   * this rule are named apex_cmp_* without the "apex_" of the type, so their
   * ids say nothing certain about the type and must never be reused.
   */
  public function testContentTypesNeverShareOneView(): void {
    $this->factory()->create($this->spec('apex_event', 'vvja', 6));
    $apex = $this->captured['id'];
    $this->factory()->create($this->spec('event', 'vvja', 6));

    $this->assertNotSame($apex, $this->captured['id']);
    $this->assertStringStartsNotWith('apex_cmp_', (string) $apex);
    $this->assertStringStartsNotWith('apex_cmp_', (string) $this->captured['id']);
  }

  /**
   * The id strips anything outside [a-z0-9_], whatever the bundle string holds.
   */
  public function testTheIdIsSanitized(): void {
    $factory = $this->factory();
    $factory->create($this->spec("apex_ev../ent<x>'\" 9", 'vvja', 6));

    $this->assertMatchesRegularExpression(
      '/^apex_compose_[a-z0-9_]+_vvja_6$/',
      (string) $this->captured['id'],
      'A bundle string containing path or quote characters reached the View '
      . 'id unsanitized. ViewSpecValidator makes that unreachable today; this '
      . 'is the line that still holds if it is ever loosened.',
    );
    $this->assertStringNotContainsString('/', (string) $this->captured['id']);
    $this->assertStringNotContainsString('.', (string) $this->captured['id']);
  }

  /**
   * The View is published-only and scoped to the spec's bundle.
   */
  public function testFiltersArePublishedOnlyAndBundleScoped(): void {
    $this->factory()->create($this->spec('apex_event', 'vvja', 6));
    $filters = $this->defaultOptions()['filters'];

    $this->assertSame('1', $filters['status']['value'], 'The published-only '
      . 'filter is gone, so a block an editor built could surface unpublished '
      . 'nodes without review.');
    $this->assertSame(
      ['apex_event' => 'apex_event'],
      $filters['type']['value'],
      'The bundle filter no longer names exactly the spec\'s bundle, so "a '
      . 'list of events" becomes a list of the whole site.',
    );
  }

  /**
   * Count and style come from the validated spec, and access is `none`.
   */
  public function testCountStyleAndAccessComeFromTheSpec(): void {
    $this->factory()->create($this->spec('apex_faq', 'vvjc', 24));
    $options = $this->defaultOptions();

    $this->assertSame(24, $options['pager']['options']['items_per_page'],
      'The item count is not the validated, clamped count from the spec.');
    $this->assertSame('vvjc_style', $options['style']['type'],
      'The style is not the installed pattern\'s style id.');
    $this->assertSame('none', $options['access']['type'],
      'Access changed from `none`. That was a deliberate choice over already-'
      . 'public published nodes; if it is now something else, say why in the '
      . 'factory rather than letting the test record the drift.');
    $this->assertSame('node_field_data', $this->captured['base_table'],
      'The base table is no longer fixed, so the template is composable from '
      . 'outside — which is the property the security note depends on.');
  }

  /**
   * A storage failure returns NULL rather than propagating.
   */
  public function testStorageFailureReturnsNull(): void {
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('getStorage')
      ->willThrowException(new \RuntimeException('no storage'));

    $factory = new ViewBlockFactory($manager, $this->fieldManager());

    $this->assertNull($factory->create($this->spec('apex_event', 'vvja', 6)));
  }

  /**
   * The `display_options` of the default display, from the captured array.
   *
   * @return array<string, mixed>
   *   The options.
   */
  private function defaultOptions(): array {
    $this->assertNotSame([], $this->captured, 'Nothing was handed to storage.');

    return $this->captured['display']['default']['display_options'];
  }

  /**
   * Builds a spec.
   *
   * @param string $bundle
   *   The source bundle.
   * @param string $patternId
   *   The pattern id.
   * @param int $count
   *   The item count.
   *
   * @return \Drupal\apex_builder_compose\Model\ViewSpec
   *   The spec.
   */
  private function spec(string $bundle, string $patternId, int $count): ViewSpec {
    $pattern = new VvjPattern(
      $patternId,
      strtoupper($patternId),
      'purpose',
      $patternId . '_style',
      NULL,
      TRUE,
    );

    return new ViewSpec($pattern, $bundle, $count);
  }

  /**
   * Builds a factory whose storage records what it is asked to create.
   *
   * @param array<string, mixed>|null $existingDisplays
   *   The displays of an existing View with the same id, or NULL for none.
   * @param bool $enabled
   *   Whether that existing View is enabled.
   *
   * @return \Drupal\apex_builder_compose\Service\Vvj\ViewBlockFactory
   *   The factory.
   */
  private function factory(?array $existingDisplays = NULL, bool $enabled = TRUE): ViewBlockFactory {
    $created = $this->createMock(EntityInterface::class);
    $created->method('save')->willReturn(1);

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('create')->willReturnCallback(
      function (array $values) use ($created): EntityInterface {
        $this->captured = $values;

        return $created;
      },
    );

    if ($existingDisplays !== NULL) {
      $old = $this->createMock(ConfigEntityInterface::class);
      $old->method('get')->with('display')->willReturn($existingDisplays);
      $old->method('status')->willReturn($enabled);
      $old->method('delete')->willReturnCallback(function (): void {
        $this->touched = TRUE;
      });
      $old->method('save')->willReturnCallback(function (): int {
        $this->touched = TRUE;

        return 2;
      });
      $storage->method('load')->willReturn($old);
    }
    else {
      $storage->method('load')->willReturn(NULL);
    }

    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('getStorage')->willReturn($storage);

    return new ViewBlockFactory($manager, $this->fieldManager());
  }

  /**
   * A field manager reporting no body field, which the factory tolerates.
   *
   * @return \Drupal\Core\Entity\EntityFieldManagerInterface
   *   The mock.
   */
  private function fieldManager(): EntityFieldManagerInterface {
    $manager = $this->createMock(EntityFieldManagerInterface::class);
    $manager->method('getFieldDefinitions')->willReturn([]);

    return $manager;
  }

}
