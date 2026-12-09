<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Preview;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\FieldSchema;
use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Service\Preview\PageSpecPreviewBuilder;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the preview renders labeled, escaped, index-tagged section cards.
 */
#[Group('apex_builder_compose')]
#[CoversClass(PageSpecPreviewBuilder::class)]
final class PageSpecPreviewBuilderTest extends UnitTestCase {

  /**
   * Builds the preview builder over a registry stubbed with a hero schema.
   *
   * @return \Drupal\apex_builder_compose\Service\Preview\PageSpecPreviewBuilder
   *   The builder under test.
   */
  private function builder(): PageSpecPreviewBuilder {
    $hero = new BundleSchema('hero', 'Hero banner', '', 'content', [
      new FieldSchema('title', 'Heading', FieldRole::Text),
      new FieldSchema('body', 'Body', FieldRole::Text),
    ]);
    $registry = $this->createMock(BundleSchemaRegistryInterface::class);
    $registry->method('getSchema')->willReturnMap([['hero', $hero]]);

    $bundleInfo = $this->createMock(EntityTypeBundleInfoInterface::class);
    $bundleInfo->method('getBundleInfo')->willReturn(['apex_faq' => ['label' => 'FAQ']]);

    return new PageSpecPreviewBuilder($registry, $bundleInfo, $this->getStringTranslationStub());
  }

  /**
   * A dynamic (view) section renders the live-content badge.
   */
  public function testDynamicSectionShowsLiveBadge(): void {
    $pattern = new VvjPattern('vvja', 'Accordion', 'p', 'views_vvja', NULL, TRUE);
    $spec = new PageSpec([
      new SectionSpec('views_bundle', [], [], new ViewSpec($pattern, 'apex_faq', 8)),
    ]);

    $badge = (string) $this->builder()->build($spec)['list']['section_0']['dynamic']['text']['#markup'];

    $this->assertStringContainsString('Live content', $badge);
    $this->assertStringContainsString('Accordion', $badge);
    $this->assertStringContainsString('FAQ', $badge);
    $this->assertStringContainsString('8', $badge);
  }

  /**
   * A section renders with its bundle label, field labels, and a data-index.
   */
  public function testSectionCardIsLabelledAndIndexed(): void {
    $spec = new PageSpec([
      new SectionSpec('hero', ['title' => 'Welcome', 'body' => 'Intro copy.']),
    ]);

    $out = $this->builder()->build($spec);
    $card = $out['list']['section_0'];

    // Top-level cards carry a data-index for client-side reordering.
    $this->assertSame('0', $card['#attributes']['data-index']);
    // The bundle label is resolved from the schema, not the machine name.
    $this->assertSame('Hero banner', $card['head']['label']['text']['#plain_text']);

    $title = $card['fields']['field_title'];
    $this->assertSame('Heading', $title['label']['text']['#plain_text']);
    $this->assertSame('Welcome', $title['value']['text']['#plain_text']);
  }

  /**
   * Long field values are truncated with an ellipsis in the preview.
   */
  public function testLongValueTruncated(): void {
    $long = str_repeat('a', 500);
    $spec = new PageSpec([new SectionSpec('hero', ['body' => $long])]);

    $rendered = $this->builder()->build($spec)['list']['section_0']['fields']['field_body']['value']['text']['#plain_text'];

    $this->assertStringEndsWith('…', $rendered);
    $this->assertLessThan(mb_strlen($long), mb_strlen($rendered));
  }

  /**
   * An empty spec renders the empty-state message, not an empty card list.
   */
  public function testEmptySpecRendersEmptyState(): void {
    $out = $this->builder()->build(new PageSpec());

    $this->assertContains('apex-builder-compose__empty', $out['#attributes']['class']);
  }

}
