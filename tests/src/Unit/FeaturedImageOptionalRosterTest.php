<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins that the featured image is optional on six content types.
 *
 * Events, people, announcements, locations and resources are often built
 * with drawings shown through Paragraphs Bundles' SVG field, which an image
 * field never holds. Testimonials often carry no author photo. A required
 * image there blocks every save and every Hatchout build of such a site.
 * Their templates already render without an image, so the field ships
 * optional.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class FeaturedImageOptionalRosterTest extends TestCase {

  /**
   * The bundles whose featured image must stay optional.
   */
  private const BUNDLES = [
    'event',
    'person',
    'announcement',
    'location',
    'resource',
    'testimonial',
  ];

  /**
   * Each listed bundle ships apex_featured_image with required: false.
   */
  public function testFeaturedImageIsOptional(): void {
    // tests/src/Unit -> tests/src -> tests -> module root.
    $root = dirname(__DIR__, 3);
    foreach (self::BUNDLES as $bundle) {
      $path = sprintf(
        '%s/modules/apex_builder_%s/config/optional/field.field.node.apex_%s.apex_featured_image.yml',
        $root,
        $bundle,
        $bundle,
      );
      $this->assertFileExists($path);
      $data = Yaml::parseFile($path);
      $this->assertArrayHasKey('required', $data, $path);
      $this->assertFalse($data['required'], sprintf('%s ships a required featured image.', $path));
    }
  }

}
