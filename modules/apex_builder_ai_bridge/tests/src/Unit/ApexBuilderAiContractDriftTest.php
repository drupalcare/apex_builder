<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Unit;

use Drupal\apex_builder_ai\Service\Gateway\AiGateway;
use Drupal\apex_builder_ai_bridge\Service\Gateway\DrupalAiBuilderGateway;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the five facts the bridge is forced to copy from apex_builder_ai.
 *
 * `AiGateway` owns these five facts as `private const`, so the bridge cannot
 * read them and they cannot be shared without editing apex_builder_ai. The
 * copies stay, and this fails the day they stop agreeing.
 *
 * Divergence costs: the two JSON instructions would make Compose coax the
 * model differently per transport, with the prompt in no log; a different
 * flood event name gives each transport its own 60-call budget, silently
 * doubling the ceiling; a different threshold or window leaves the wrong
 * number.
 *
 * A Unit test: it compares two class constants and needs no container.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
final class ApexBuilderAiContractDriftTest extends UnitTestCase {

  /**
   * Every constant the bridge restates, and its owner's name for it.
   *
   * @return list<array{string, string}>
   *   Tuples of [owner constant, bridge constant].
   */
  public static function pinnedConstants(): array {
    return [
      ['FLOOD_EVENT', 'FLOOD_EVENT'],
      ['MAX_CALLS_PER_WINDOW', 'MAX_CALLS_PER_WINDOW'],
      ['WINDOW_SECONDS', 'WINDOW_SECONDS'],
      ['JSON_INSTRUCTION', 'JSON_INSTRUCTION'],
      ['JSON_RETRY_INSTRUCTION', 'JSON_RETRY_INSTRUCTION'],
    ];
  }

  /**
   * The bridge's copy equals apex_builder_ai's original, value for value.
   *
   * @param string $ownerConstant
   *   The constant name on AiGateway.
   * @param string $bridgeConstant
   *   The constant name on DrupalAiBuilderGateway.
   */
  #[\PHPUnit\Framework\Attributes\DataProvider('pinnedConstants')]
  public function testEachCopiedConstantStillMatchesItsOwner(
    string $ownerConstant,
    string $bridgeConstant,
  ): void {
    self::assertSame(
      $this->constantOf(AiGateway::class, $ownerConstant),
      $this->constantOf(DrupalAiBuilderGateway::class, $bridgeConstant),
      sprintf(
        'AiGateway::%s and DrupalAiBuilderGateway::%s have diverged. '
        . 'They are one fact with two copies; fix the bridge, or move the '
        . 'fact somewhere both can read.',
        $ownerConstant,
        $bridgeConstant,
      ),
    );
  }

  /**
   * The owner still HAS every constant this test claims to pin.
   *
   * The control for the test above: a deleted pairing would simply stop being
   * compared. This asserts the roster is still five and still real.
   */
  public function testThePinnedRosterStillDescribesBothClasses(): void {
    $owner = (new \ReflectionClass(AiGateway::class))->getConstants();
    $bridge = (new \ReflectionClass(DrupalAiBuilderGateway::class))
      ->getConstants();

    foreach (self::pinnedConstants() as [$ownerName, $bridgeName]) {
      self::assertArrayHasKey($ownerName, $owner);
      self::assertArrayHasKey($bridgeName, $bridge);
    }

    self::assertCount(
      5,
      self::pinnedConstants(),
      'If apex_builder_ai grew a sixth private fact the bridge restates, '
      . 'add it here — this count is the reminder.',
    );
  }

  /**
   * Reads a private class constant.
   *
   * @param class-string $class
   *   The class holding the constant.
   * @param string $name
   *   The constant name.
   *
   * @return mixed
   *   The constant's value.
   */
  private function constantOf(string $class, string $name): mixed {
    return (new \ReflectionClassConstant($class, $name))->getValue();
  }

}
