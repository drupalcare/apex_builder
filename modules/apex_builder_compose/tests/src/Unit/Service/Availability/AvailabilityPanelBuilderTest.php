<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Availability;

use Drupal\apex_builder_compose\Model\ModuleAvailability;
use Drupal\apex_builder_compose\Service\Availability\AvailabilityPanelBuilder;
use Drupal\apex_builder_compose\Service\Availability\AvailabilityProviderInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the availability panel renders status by word (not color alone).
 */
#[Group('apex_builder_compose')]
#[CoversClass(AvailabilityPanelBuilder::class)]
final class AvailabilityPanelBuilderTest extends UnitTestCase {

  /**
   * Builds the panel builder over a provider stubbed with fixed modules.
   *
   * @return \Drupal\apex_builder_compose\Service\Availability\AvailabilityPanelBuilder
   *   The builder under test.
   */
  private function builder(): AvailabilityPanelBuilder {
    $provider = $this->createMock(AvailabilityProviderInterface::class);
    $provider->method('paragraphBundleModules')->willReturn([
      new ModuleAvailability('paragraph_bundle_hero', 'Hero', 'A hero banner.', TRUE),
      new ModuleAvailability('paragraph_bundle_tabs', 'Tabs', 'Tabbed panels.', FALSE),
    ]);
    $provider->method('vvjPatterns')->willReturn([
      new ModuleAvailability('vvjs', 'Slideshow', 'A slideshow.', FALSE, 'https://www.drupal.org/project/vvjs'),
    ]);

    return new AvailabilityPanelBuilder($provider, $this->getStringTranslationStub());
  }

  /**
   * The panel is a collapsed details with both groups.
   */
  public function testPanelShape(): void {
    $panel = $this->builder()->build();

    $this->assertSame('details', $panel['#type']);
    $this->assertFalse($panel['#open']);
    $this->assertArrayHasKey('bundles', $panel);
    $this->assertArrayHasKey('patterns', $panel);
  }

  /**
   * An enabled module shows the word "Enabled" and the enabled modifier class.
   */
  public function testEnabledRowCarriesWordAndClass(): void {
    $row = $this->builder()->build()['bundles']['list']['item_0'];

    $this->assertSame('Enabled', (string) $row['status']['text']['#plain_text']);
    $this->assertContains('apex-builder-compose__avail-item--enabled', $row['#attributes']['class']);
    $this->assertSame('Hero', (string) $row['label']['text']['#plain_text']);
  }

  /**
   * A disabled module shows "Not enabled" and no install link when suite-local.
   */
  public function testDisabledSuiteRowHasNoInstallLink(): void {
    $row = $this->builder()->build()['bundles']['list']['item_1'];

    $this->assertSame('Not enabled', (string) $row['status']['text']['#plain_text']);
    $this->assertContains('apex-builder-compose__avail-item--disabled', $row['#attributes']['class']);
    $this->assertArrayNotHasKey('install', $row);
  }

  /**
   * A disabled VVJ pattern links to its drupal.org project.
   */
  public function testDisabledVvjRowLinksToProject(): void {
    $row = $this->builder()->build()['patterns']['list']['item_0'];

    $this->assertArrayHasKey('install', $row);
    $this->assertSame('https://www.drupal.org/project/vvjs', $row['install']['#attributes']['href']);
  }

}
