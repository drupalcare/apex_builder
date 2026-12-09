<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The per-type, per-mode parent class (owner rule D16).
 */
#[Group('apex_builder')]
final class ParentClassTest extends TestCase {

  /**
   * The class is apex-<type without apex_, dashes>-<mode>.
   */
  #[DataProvider('nameCases')]
  public function testParentClass(string $bundle, string $mode, string $expected): void {
    $this->assertSame($expected, ApexBuilderCtHooks::parentClass($bundle, $mode));
  }

  /**
   * Cases for testParentClass().
   *
   * @return array<string, array{string, string, string}>
   *   Bundle, view mode, expected class.
   */
  public static function nameCases(): array {
    return [
      'article full' => ['apex_article', 'full', 'apex-article-full'],
      'case study card' => ['apex_case_study', 'card', 'apex-case-study-card'],
      'faq row' => ['apex_faq', 'row', 'apex-faq-row'],
      'testimonial quote' => ['apex_testimonial', 'quote', 'apex-testimonial-quote'],
      'default view mode is full' => ['apex_event', 'default', 'apex-event-full'],
      'compact' => ['apex_location', 'compact', 'apex-location-compact'],
    ];
  }

  /**
   * Every styled bundle yields a distinct class in every mode.
   */
  public function testEveryStyledBundleAndModeIsUnique(): void {
    $seen = [];
    foreach (ApexBuilderCtHooks::STYLED_BUNDLES as $bundle) {
      foreach (ApexBuilderCtHooks::CLASS_MODES as $mode) {
        $seen[ApexBuilderCtHooks::parentClass($bundle, $mode)] = TRUE;
      }
    }
    $this->assertCount(count(ApexBuilderCtHooks::STYLED_BUNDLES) * count(ApexBuilderCtHooks::CLASS_MODES), $seen);
  }

}
