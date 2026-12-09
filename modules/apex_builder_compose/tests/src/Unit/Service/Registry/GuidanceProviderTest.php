<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Registry;

use Drupal\apex_builder_compose\Placement;
use Drupal\apex_builder_compose\Service\Registry\GuidanceProvider;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the blueprint parser reads placement, children, and hints.
 */
#[Group('apex_builder_compose')]
#[CoversClass(GuidanceProvider::class)]
final class GuidanceProviderTest extends UnitTestCase {

  /**
   * Builds a provider pointed at the test fixture blueprint.
   *
   * @return \Drupal\apex_builder_compose\Service\Registry\GuidanceProvider
   *   The provider under test.
   */
  private function provider(): GuidanceProvider {
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')
      ->willReturn(dirname(__DIR__, 4) . '/fixtures/guidance');

    return new GuidanceProvider($resolver);
  }

  /**
   * Description, category, and hint are read; placement defaults to null.
   */
  public function testScalarFields(): void {
    $g = $this->provider()->get('alpha_bundle');
    $this->assertNotNull($g);
    $this->assertSame('Alpha block.', $g->description);
    $this->assertSame('content', $g->category);
    $this->assertSame('Use sparingly.', $g->hint);
    $this->assertNull($g->placement);
    $this->assertTrue($g->expose);
  }

  /**
   * A valid placement string parses to the enum.
   */
  public function testPlacementParses(): void {
    $this->assertSame(Placement::Child, $this->provider()->get('beta_section_bundle')?->placement);
  }

  /**
   * An invalid placement is dropped; children keep only string values.
   */
  public function testInvalidPlacementAndChildrenFiltering(): void {
    $g = $this->provider()->get('gamma_bundle');
    $this->assertNotNull($g);
    $this->assertNull($g->placement);
    $this->assertSame(['one_bundle', 'two_bundle'], $g->children);
  }

  /**
   * Expose:false is honored; an unknown bundle has no guidance.
   */
  public function testExposeAndUnknown(): void {
    $this->assertFalse($this->provider()->get('delta_bundle')?->expose);
    $this->assertNull($this->provider()->get('missing_bundle'));
  }

}
