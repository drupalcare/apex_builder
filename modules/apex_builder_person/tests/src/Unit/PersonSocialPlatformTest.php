<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_person\Unit;

use Drupal\apex_builder_person\Hook\ApexBuilderPersonCtHooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Profile links are labelled with the platform name, never the URL.
 */
#[Group('apex_builder_person')]
final class PersonSocialPlatformTest extends TestCase {

  /**
   * The platform is derived from the URL host.
   */
  #[DataProvider('hosts')]
  public function testPlatformLabel(string $uri, string $expected): void {
    $this->assertSame($expected, ApexBuilderPersonCtHooks::platformLabel($uri));
  }

  /**
   * URI => label, including the fallbacks.
   *
   * @return array<string, array{string, string}>
   *   Cases.
   */
  public static function hosts(): array {
    return [
      'linkedin' => ['https://www.linkedin.com/in/dana', 'LinkedIn'],
      'subdomain' => ['https://uk.linkedin.com/in/dana', 'LinkedIn'],
      'x' => ['https://twitter.com/dana', 'X'],
      'github' => ['https://github.com/dana', 'GitHub'],
      'unknown host' => ['https://dana.example.org/me', 'dana.example.org'],
      'lookalike is not a match' => ['https://notlinkedin.com/x', 'notlinkedin.com'],
      'no host' => ['internal:/about', 'internal:/about'],
    ];
  }

}
