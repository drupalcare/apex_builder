<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Compose;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\FieldSchema;
use Drupal\apex_builder_compose\Placement;
use Drupal\apex_builder_compose\Service\Compose\SpecValidator;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\apex_builder_compose\Service\Vvj\ViewSpecValidatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests validation of untrusted AI page JSON against the registry.
 */
#[Group('apex_builder_compose')]
#[CoversClass(SpecValidator::class)]
final class SpecValidatorTest extends TestCase {

  /**
   * The validator under test.
   *
   * @var \Drupal\apex_builder_compose\Service\Compose\SpecValidator
   */
  private SpecValidator $validator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $schemas = [
      'hero_bundle' => new BundleSchema('hero_bundle', 'Hero', 'Hero', 'content', [
        new FieldSchema('pb_content_title', 'Title', FieldRole::Text),
        new FieldSchema('pb_content_body', 'Body', FieldRole::Text),
        new FieldSchema('pb_content_image', 'Image', FieldRole::Image),
      ]),
      'accordion_bundle' => new BundleSchema('accordion_bundle', 'Accordion', 'Accordion', 'content', [
        new FieldSchema('pb_content_title', 'Title', FieldRole::Text),
        new FieldSchema('pb_content_accordion_section', 'Sections', FieldRole::Children, ['accordion_section_bundle']),
      ]),
      'accordion_section_bundle' => new BundleSchema('accordion_section_bundle', 'Section', 'Section', 'content', [
        new FieldSchema('pb_content_accordion_title', 'Title', FieldRole::Text),
        new FieldSchema('pb_content_accordion_body', 'Body', FieldRole::Children, []),
      ], Placement::Child),
      'simple_bundle' => new BundleSchema('simple_bundle', 'Simple', 'Simple', 'content', [
        new FieldSchema('pb_content_body', 'Body', FieldRole::Text),
      ]),
    ];

    $registry = $this->createMock(BundleSchemaRegistryInterface::class);
    $registry->method('getSchema')
      ->willReturnCallback(static fn (string $bundle): ?BundleSchema => $schemas[$bundle] ?? NULL);

    $this->validator = new SpecValidator(
      $registry,
      $this->createMock(ViewSpecValidatorInterface::class),
    );
  }

  /**
   * Non-array or missing sections yield an empty page.
   */
  public function testEmptyInputs(): void {
    $this->assertSame([], $this->validator->validate([])->sections);
    $this->assertSame([], $this->validator->validate(['sections' => 'nope'])->sections);
  }

  /**
   * A valid section keeps only fillable, known fields with clean values.
   */
  public function testKeepsFillableFieldsOnly(): void {
    $page = $this->validator->validate([
      'sections' => [
        [
          'bundle' => 'hero_bundle',
          'fields' => [
            'pb_content_title' => '  Welcome  ',
            'pb_content_body' => 'Body text.',
            'pb_content_image' => 'not-fillable',
            'unknown_field' => 'dropped',
          ],
        ],
      ],
    ]);

    $this->assertCount(1, $page->sections);
    $section = $page->sections[0];
    $this->assertSame('hero_bundle', $section->bundle);
    $this->assertSame(
      ['pb_content_title' => 'Welcome', 'pb_content_body' => 'Body text.'],
      $section->fields,
    );
  }

  /**
   * Unknown bundles are dropped; valid ones survive.
   */
  public function testUnknownBundleDropped(): void {
    $page = $this->validator->validate([
      'sections' => [
        ['bundle' => 'does_not_exist', 'fields' => ['x' => 'y']],
        ['bundle' => 'simple_bundle', 'fields' => ['pb_content_body' => 'Hi']],
        ['bundle' => 42],
        'not-an-array',
      ],
    ]);

    $this->assertCount(1, $page->sections);
    $this->assertSame('simple_bundle', $page->sections[0]->bundle);
  }

  /**
   * Children go into real container fields, restricted to allowed bundles.
   */
  public function testNestedChildrenValidated(): void {
    $page = $this->validator->validate([
      'sections' => [
        [
          'bundle' => 'accordion_bundle',
          'fields' => ['pb_content_title' => 'Pricing'],
          'children' => [
            'pb_content_accordion_section' => [
              ['bundle' => 'accordion_section_bundle', 'fields' => ['pb_content_accordion_title' => 'Starter']],
              // Not an allowed child of the accordion — dropped.
              ['bundle' => 'hero_bundle', 'fields' => ['pb_content_title' => 'Nope']],
            ],
            // Not a real container field — dropped.
            'made_up_field' => [['bundle' => 'simple_bundle']],
          ],
        ],
      ],
    ]);

    $this->assertCount(1, $page->sections);
    $children = $page->sections[0]->children;
    $this->assertArrayHasKey('pb_content_accordion_section', $children);
    $this->assertArrayNotHasKey('made_up_field', $children);
    $this->assertCount(1, $children['pb_content_accordion_section']);
    $this->assertSame('accordion_section_bundle', $children['pb_content_accordion_section'][0]->bundle);
  }

  /**
   * A child-only bundle is rejected at the top level but valid as a child.
   */
  public function testChildOnlyBundleRejectedAtTopLevel(): void {
    $page = $this->validator->validate([
      'sections' => [
        // Child-only: not allowed as a top-level section.
        ['bundle' => 'accordion_section_bundle', 'fields' => ['pb_content_accordion_title' => 'X']],
        ['bundle' => 'simple_bundle', 'fields' => ['pb_content_body' => 'ok']],
      ],
    ]);

    $this->assertCount(1, $page->sections);
    $this->assertSame('simple_bundle', $page->sections[0]->bundle);
  }

  /**
   * Section and child counts are clamped.
   */
  public function testCountsClamped(): void {
    $sections = array_fill(0, 40, ['bundle' => 'simple_bundle', 'fields' => ['pb_content_body' => 'x']]);
    $page = $this->validator->validate(['sections' => $sections]);
    $this->assertCount(30, $page->sections);
  }

  /**
   * Non-scalar, empty, and over-long values are handled safely.
   */
  public function testValueSanitization(): void {
    $page = $this->validator->validate([
      'sections' => [
        [
          'bundle' => 'hero_bundle',
          'fields' => [
            'pb_content_title' => ['an', 'array'],
            'pb_content_body' => str_repeat('a', 25000),
          ],
        ],
      ],
    ]);

    $fields = $page->sections[0]->fields;
    // Array value dropped.
    $this->assertArrayNotHasKey('pb_content_title', $fields);
    // Over-long value truncated to the cap.
    $this->assertSame(20000, mb_strlen($fields['pb_content_body']));
  }

}
