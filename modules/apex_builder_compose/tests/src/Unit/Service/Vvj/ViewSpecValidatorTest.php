<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Vvj;

use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Service\Vvj\ViewSpecValidator;
use Drupal\apex_builder_compose\Service\Vvj\VvjPatternProviderInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the view-spec trust boundary accepts good and rejects bad input.
 */
#[Group('apex_builder_compose')]
#[CoversClass(ViewSpecValidator::class)]
final class ViewSpecValidatorTest extends UnitTestCase {

  /**
   * The validator under test.
   *
   * @var \Drupal\apex_builder_compose\Service\Vvj\ViewSpecValidator
   */
  private ViewSpecValidator $validator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $installed = new VvjPattern('vvja', 'Accordion', 'p', 'views_vvja', NULL, TRUE);
    $notInstalled = new VvjPattern('vvjb', 'Carousel', 'p', 'views_vvjb', NULL, FALSE);
    $patterns = $this->createMock(VvjPatternProviderInterface::class);
    $patterns->method('get')->willReturnMap([
      ['vvja', $installed],
      ['vvjb', $notInstalled],
      ['nope', NULL],
    ]);

    $bundleInfo = $this->createMock(EntityTypeBundleInfoInterface::class);
    $bundleInfo->method('getBundleInfo')->with('node')->willReturn(['apex_faq' => ['label' => 'FAQ']]);

    $this->validator = new ViewSpecValidator($patterns, $bundleInfo);
  }

  /**
   * A valid descriptor yields a spec with the count clamped.
   */
  public function testValidDescriptorClampsCount(): void {
    $spec = $this->validator->validate(['pattern' => 'vvja', 'source' => 'apex_faq', 'count' => 99]);
    $this->assertNotNull($spec);
    $this->assertSame('vvja', $spec->pattern->id);
    $this->assertSame('apex_faq', $spec->sourceBundle);
    $this->assertSame(24, $spec->count);

    // A missing count falls back to the default.
    $this->assertSame(6, $this->validator->validate(['pattern' => 'vvja', 'source' => 'apex_faq'])?->count);
    // A zero/negative count clamps up to 1.
    $this->assertSame(1, $this->validator->validate(['pattern' => 'vvja', 'source' => 'apex_faq', 'count' => 0])?->count);
  }

  /**
   * A non-string `pattern` or `source` is refused, not coerced.
   *
   * `testRejectsBadInput` passes only strings, so nothing else reaches the
   * `is_string()` guards. This validator is the seam between a model's
   * free-form JSON and code that creates paragraphs and Views blocks, and
   * `completeJson()` returns `array<string, mixed>`, so a reply such as
   * `{"pattern": ["vvja"], "source": 123}` reaches it. Without the guards it
   * would flow into `patterns->get()` and `isset($bundleInfo[$source])`.
   *
   * The contract is `mixed` in, `?ViewSpec` out: every malformed shape leaves
   * as NULL.
   */
  public function testNonStringPatternOrSourceIsRefused(): void {
    $cases = [
      'pattern as a list' => ['pattern' => ['vvja'], 'source' => 'apex_faq'],
      'pattern as an int' => ['pattern' => 1, 'source' => 'apex_faq'],
      'pattern as a map' => ['pattern' => ['id' => 'vvja'], 'source' => 'apex_faq'],
      'source as an int' => ['pattern' => 'vvja', 'source' => 1],
      'source as a list' => ['pattern' => 'vvja', 'source' => ['apex_faq']],
      'both non-string' => ['pattern' => 1, 'source' => 2],
    ];

    foreach ($cases as $label => $raw) {
      $this->assertNull(
        $this->validator->validate($raw),
        sprintf(
          'A descriptor with %s was accepted. This is the boundary between a '
          . 'model reply and code that creates entities and Views blocks: '
          . 'anything that is not a string must leave as NULL, not be coerced '
          . 'or passed on to a typed lookup.',
          $label,
        ),
      );
    }
  }

  /**
   * The control: a well-formed descriptor still validates.
   *
   * Without this, a validator that refused everything would satisfy the test
   * above — the same reason the parser test in `apex_builder_ai` has one.
   */
  public function testWellFormedDescriptorStillValidates(): void {
    $this->assertNotNull(
      $this->validator->validate(['pattern' => 'vvja', 'source' => 'apex_faq']),
    );
  }

  /**
   * Uninstalled patterns, unknown patterns, and unknown sources are rejected.
   */
  public function testRejectsBadInput(): void {
    $this->assertNull($this->validator->validate(['pattern' => 'vvjb', 'source' => 'apex_faq']));
    $this->assertNull($this->validator->validate(['pattern' => 'nope', 'source' => 'apex_faq']));
    $this->assertNull($this->validator->validate(['pattern' => 'vvja', 'source' => 'made_up']));
    $this->assertNull($this->validator->validate(['pattern' => 'vvja']));
    $this->assertNull($this->validator->validate('not-an-array'));
  }

}
