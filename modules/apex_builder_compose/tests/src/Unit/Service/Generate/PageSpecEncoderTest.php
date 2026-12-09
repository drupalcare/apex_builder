<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Generate;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Service\Generate\PageSpecEncoder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the encoder emits the validator's raw shape and omits empties.
 */
#[Group('apex_builder_compose')]
#[CoversClass(PageSpecEncoder::class)]
final class PageSpecEncoderTest extends UnitTestCase {

  /**
   * A spec encodes to the exact sections/fields/children shape.
   */
  public function testEncodesNestedSpec(): void {
    $spec = new PageSpec([
      new SectionSpec('hero', ['title' => 'Hi', 'body' => 'Yo']),
      new SectionSpec('acc', [], [
        'items' => [new SectionSpec('item', ['t' => 'One'])],
      ]),
      // No fields, no children: bundle only.
      new SectionSpec('spacer'),
    ]);

    $expected = [
      'sections' => [
        ['bundle' => 'hero', 'fields' => ['title' => 'Hi', 'body' => 'Yo']],
        [
          'bundle' => 'acc',
          'children' => [
            'items' => [['bundle' => 'item', 'fields' => ['t' => 'One']]],
          ],
        ],
        ['bundle' => 'spacer'],
      ],
    ];

    $this->assertSame($expected, (new PageSpecEncoder())->encode($spec));
  }

  /**
   * An empty spec encodes to an empty sections list, not null.
   */
  public function testEncodesEmptySpec(): void {
    $this->assertSame(
      ['sections' => []],
      (new PageSpecEncoder())->encode(new PageSpec()),
    );
  }

}
