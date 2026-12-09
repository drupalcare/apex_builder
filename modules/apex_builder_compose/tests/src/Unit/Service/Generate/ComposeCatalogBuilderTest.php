<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Generate;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\FieldSchema;
use Drupal\apex_builder_compose\Placement;
use Drupal\apex_builder_compose\Service\Generate\ComposeCatalogBuilder;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the catalog renders bundles, fields, containers, and media slots.
 */
#[Group('apex_builder_compose')]
#[CoversClass(ComposeCatalogBuilder::class)]
final class ComposeCatalogBuilderTest extends UnitTestCase {

  /**
   * Builds a catalog builder over a registry stubbed with the given schemas.
   *
   * @param array<string, \Drupal\apex_builder_compose\Model\BundleSchema> $schemas
   *   The schemas the registry should expose.
   *
   * @return \Drupal\apex_builder_compose\Service\Generate\ComposeCatalogBuilder
   *   The builder under test.
   */
  private function builder(array $schemas): ComposeCatalogBuilder {
    $registry = $this->createMock(BundleSchemaRegistryInterface::class);
    $registry->method('getExposedSchemas')->willReturn($schemas);

    return new ComposeCatalogBuilder($registry);
  }

  /**
   * Child-only bundles go under CHILD SECTIONS and name their parent.
   */
  public function testChildSectionsAreSeparatedAndAttributed(): void {
    $grid = new BundleSchema('grid_bundle', 'Grid', 'A grid.', 'layout', [
      new FieldSchema('g_items', 'Cells', FieldRole::Children, ['card_bundle']),
    ], Placement::Top);
    $card = new BundleSchema('card_bundle', 'Card', 'A card.', 'content', [
      new FieldSchema('c_title', 'Title', FieldRole::Text),
    ], Placement::Child);

    $out = $this->builder(['grid_bundle' => $grid, 'card_bundle' => $card])->build();

    $this->assertStringContainsString('PAGE SECTIONS', $out);
    $this->assertStringContainsString('CHILD SECTIONS', $out);
    // The grid is a page section; the card is listed after, as a child.
    $this->assertLessThan(strpos($out, '"card_bundle"'), strpos($out, '"grid_bundle"'));
    $this->assertLessThan(strpos($out, '"card_bundle"'), strpos($out, 'CHILD SECTIONS'));
    // The card names its parent container.
    $this->assertStringContainsString('only inside: grid_bundle', $out);
  }

  /**
   * An empty site yields a clear "nothing available" line, not an empty string.
   */
  public function testEmptyCatalog(): void {
    $this->assertStringContainsString(
      'No section types',
      $this->builder([])->build(),
    );
  }

  /**
   * A leaf bundle lists its id, category, description, and text fields.
   */
  public function testLeafBundleIsDescribed(): void {
    $hero = new BundleSchema('hero', 'Hero', 'A big intro banner.', 'content', [
      new FieldSchema('h_title', 'Heading', FieldRole::Text),
      new FieldSchema('h_link', 'Button', FieldRole::Link),
      new FieldSchema('h_image', 'Image', FieldRole::Image),
    ]);

    $out = $this->builder(['hero' => $hero])->build();

    $this->assertStringContainsString('"hero" [content]: A big intro banner.', $out);
    $this->assertStringContainsString('h_title (Heading)', $out);
    $this->assertStringContainsString('h_link (Button)', $out);
    // The image is a media slot, not writable text.
    $this->assertStringContainsString('media slots', $out);
    $this->assertStringContainsString('h_image', $out);
  }

  /**
   * A container bundle advertises its field and its allowed child bundles.
   */
  public function testContainerListsChildBundles(): void {
    $acc = new BundleSchema('acc', 'Accordion', 'Collapsible panels.', 'layout', [
      new FieldSchema('a_items', 'Panels', FieldRole::Children, ['acc_item']),
    ]);

    $out = $this->builder(['acc' => $acc])->build();

    $this->assertStringContainsString('nest sections in:', $out);
    $this->assertStringContainsString('a_items (child types: acc_item)', $out);
  }

  /**
   * A container with no restriction says any section type is allowed.
   */
  public function testUnrestrictedContainer(): void {
    $grid = new BundleSchema('grid', 'Grid', 'A grid.', 'layout', [
      new FieldSchema('g_items', 'Cells', FieldRole::Children, []),
    ]);

    $this->assertStringContainsString(
      'g_items (child types: any section type)',
      $this->builder(['grid' => $grid])->build(),
    );
  }

}
