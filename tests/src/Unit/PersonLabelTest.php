<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use Drupal\apex_builder\Helper\PersonLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The person-label fallback (D14) and the one-source drift check.
 */
#[Group('apex_builder')]
final class PersonLabelTest extends TestCase {

  /**
   * The short title wins; empty or blank falls back to the title.
   */
  #[DataProvider('pickCases')]
  public function testPick(string $short, string $title, string $expected): void {
    $this->assertSame($expected, PersonLabel::pick($short, $title));
  }

  /**
   * Cases for testPick().
   *
   * @return array<string, array{string, string, string}>
   *   Short title, title, expected.
   */
  public static function pickCases(): array {
    return [
      'short title wins' => ['Sample person', 'Sample person: a contributor profile with every field', 'Sample person'],
      'short title is trimmed' => ['  Sample person ', 'Long', 'Sample person'],
      'empty falls back' => ['', 'Alaa Haddad', 'Alaa Haddad'],
      'blank falls back' => ["  \n", 'Alaa Haddad', 'Alaa Haddad'],
    ];
  }

  /**
   * Only the helper may decide a short title or swap a label (one source).
   */
  public function testNoSecondCopyOfTheLogic(): void {
    $root = dirname(__DIR__, 3);
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/modules', \FilesystemIterator::SKIP_DOTS));
    $offenders = [];
    foreach ($iterator as $file) {
      $path = $file->getPathname();
      if (!str_ends_with($path, '.php') || !str_contains($path, '/src/')) {
        continue;
      }
      $code = (string) file_get_contents($path);
      if (preg_match('/function\s+(shortTitle|swapLabel)\s*\(/', $code)) {
        $offenders[] = $path;
      }
    }
    $this->assertSame([], $offenders, 'shortTitle()/swapLabel() live only in Helper/PersonLabel.php.');
  }

}
