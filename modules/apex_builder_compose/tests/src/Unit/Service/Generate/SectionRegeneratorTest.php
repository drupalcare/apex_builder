<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Generate;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\FieldSchema;
use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;
use Drupal\apex_builder_compose\Service\Generate\SectionRegenerator;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the regenerator prompts per-bundle and re-validates the result.
 */
#[Group('apex_builder_compose')]
#[CoversClass(SectionRegenerator::class)]
final class SectionRegeneratorTest extends UnitTestCase {

  /**
   * A known bundle is prompted with its fields and the validated copy returned.
   */
  public function testRegeneratesKnownBundle(): void {
    $hero = new BundleSchema('hero', 'Hero', '', 'content', [
      new FieldSchema('pb_content_title', 'Title', FieldRole::Text),
    ]);
    $registry = $this->createMock(BundleSchemaRegistryInterface::class);
    $registry->method('getSchema')->willReturn($hero);

    $captured = NULL;
    $gateway = $this->createMock(AiGatewayInterface::class);
    $gateway->method('completeJson')->willReturnCallback(function (string $system) use (&$captured) {
      $captured = $system;
      return ['fields' => ['pb_content_title' => 'Fresh headline']];
    });

    $validator = $this->createMock(SpecValidatorInterface::class);
    $validator->method('validate')->willReturn(
      new PageSpec([new SectionSpec('hero', ['pb_content_title' => 'Fresh headline'])]),
    );

    $fields = (new SectionRegenerator($gateway, $registry, $validator))->regenerate('A brief', 'hero');

    $this->assertSame(['pb_content_title' => 'Fresh headline'], $fields);
    // The prompt names the bundle and its fillable field.
    $this->assertStringContainsString('Hero', (string) $captured);
    $this->assertStringContainsString('pb_content_title (Title)', (string) $captured);
  }

  /**
   * An unknown bundle yields no fields and never calls the model.
   */
  public function testUnknownBundleReturnsEmpty(): void {
    $registry = $this->createMock(BundleSchemaRegistryInterface::class);
    $registry->method('getSchema')->willReturn(NULL);

    $gateway = $this->createMock(AiGatewayInterface::class);
    $gateway->expects($this->never())->method('completeJson');

    $validator = $this->createMock(SpecValidatorInterface::class);

    $this->assertSame([], (new SectionRegenerator($gateway, $registry, $validator))->regenerate('x', 'nope'));
  }

}
