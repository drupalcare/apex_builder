<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Generate;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Service\Generate\ComposeCatalogBuilderInterface;
use Drupal\apex_builder_compose\Service\Generate\SpecGenerator;
use Drupal\apex_builder_compose\Service\Vvj\VvjPatternProviderInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the generator prompts the gateway with the catalog and returns JSON.
 */
#[Group('apex_builder_compose')]
#[CoversClass(SpecGenerator::class)]
final class SpecGeneratorTest extends UnitTestCase {

  /**
   * Builds a generator over the given gateway, catalog, and installed patterns.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The AI gateway.
   * @param \Drupal\apex_builder_compose\Service\Generate\ComposeCatalogBuilderInterface $catalog
   *   The section catalog builder.
   * @param array<string, \Drupal\apex_builder_compose\Model\VvjPattern> $installed
   *   Installed VVJ patterns to advertise.
   *
   * @return \Drupal\apex_builder_compose\Service\Generate\SpecGenerator
   *   The generator under test.
   */
  private function generator(AiGatewayInterface $gateway, ComposeCatalogBuilderInterface $catalog, array $installed = []): SpecGenerator {
    $patterns = $this->createMock(VvjPatternProviderInterface::class);
    $patterns->method('installed')->willReturn($installed);
    $bundleInfo = $this->createMock(EntityTypeBundleInfoInterface::class);
    $bundleInfo->method('getBundleInfo')->willReturn(['apex_faq' => ['label' => 'FAQ']]);

    return new SpecGenerator($gateway, $catalog, $patterns, $bundleInfo);
  }

  /**
   * The generated system prompt embeds the catalog and the JSON contract.
   */
  public function testSystemPromptCarriesCatalogAndContract(): void {
    $catalog = $this->createMock(ComposeCatalogBuilderInterface::class);
    $catalog->method('build')->willReturn('CATALOG_MARKER');

    $captured = NULL;
    $gateway = $this->createMock(AiGatewayInterface::class);
    $gateway->expects($this->once())
      ->method('completeJson')
      ->willReturnCallback(function (string $system, string $user) use (&$captured) {
        $captured = [$system, $user];
        return ['sections' => []];
      });

    $result = $this->generator($gateway, $catalog)->generate('A pricing page');

    $this->assertSame(['sections' => []], $result);
    $this->assertNotNull($captured);
    // The catalog is injected into the system prompt.
    $this->assertStringContainsString('CATALOG_MARKER', $captured[0]);
    // The contract mentions the required top-level "sections" key.
    $this->assertStringContainsString('"sections"', $captured[0]);
    // The brief is passed through verbatim as the user prompt.
    $this->assertSame('A pricing page', $captured[1]);
    // No dynamic-sections block when no pattern is installed.
    $this->assertStringNotContainsString('DYNAMIC SECTIONS', $captured[0]);
  }

  /**
   * An installed pattern adds the dynamic-sections block to the prompt.
   */
  public function testInstalledPatternAddsDynamicBlock(): void {
    $catalog = $this->createMock(ComposeCatalogBuilderInterface::class);
    $catalog->method('build')->willReturn('CATALOG');

    $captured = NULL;
    $gateway = $this->createMock(AiGatewayInterface::class);
    $gateway->method('completeJson')->willReturnCallback(function (string $system) use (&$captured) {
      $captured = $system;
      return ['sections' => []];
    });

    $pattern = new VvjPattern('vvja', 'Accordion', 'For FAQs.', 'views_vvja', NULL, TRUE);
    $this->generator($gateway, $catalog, ['vvja' => $pattern])->generate('FAQs page');

    $this->assertStringContainsString('DYNAMIC SECTIONS', $captured);
    $this->assertStringContainsString('vvja (Accordion)', $captured);
    $this->assertStringContainsString('apex_faq (FAQ)', $captured);
  }

  /**
   * IsAvailable() reflects the gateway's readiness.
   */
  public function testAvailabilityDelegatesToGateway(): void {
    $catalog = $this->createMock(ComposeCatalogBuilderInterface::class);

    $gateway = $this->createMock(AiGatewayInterface::class);
    $gateway->method('isAvailable')->willReturn(FALSE);

    $this->assertFalse($this->generator($gateway, $catalog)->isAvailable());
  }

}
