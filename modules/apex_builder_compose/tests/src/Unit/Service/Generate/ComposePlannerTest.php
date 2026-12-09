<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Generate;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;
use Drupal\apex_builder_compose\Service\Generate\ComposePlanner;
use Drupal\apex_builder_compose\Service\Generate\SpecGeneratorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the planner pipes the raw generated spec through the validator.
 */
#[Group('apex_builder_compose')]
#[CoversClass(ComposePlanner::class)]
final class ComposePlannerTest extends UnitTestCase {

  /**
   * Plan() feeds the generated array to the validator and returns its spec.
   */
  public function testPlanValidatesGeneratedSpec(): void {
    $raw = ['sections' => [['bundle' => 'hero']]];
    $validated = new PageSpec([new SectionSpec('hero')]);

    $generator = $this->createMock(SpecGeneratorInterface::class);
    $generator->expects($this->once())
      ->method('generate')
      ->with('A hero page')
      ->willReturn($raw);

    $validator = $this->createMock(SpecValidatorInterface::class);
    $validator->expects($this->once())
      ->method('validate')
      ->with($raw)
      ->willReturn($validated);

    $planner = new ComposePlanner($generator, $validator);

    $this->assertSame($validated, $planner->plan('A hero page'));
  }

  /**
   * IsAvailable() reflects the generator's readiness.
   */
  public function testAvailabilityDelegatesToGenerator(): void {
    $generator = $this->createMock(SpecGeneratorInterface::class);
    $generator->method('isAvailable')->willReturn(TRUE);
    $validator = $this->createMock(SpecValidatorInterface::class);

    $this->assertTrue((new ComposePlanner($generator, $validator))->isAvailable());
  }

}
