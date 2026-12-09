<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use Drupal\apex_builder\Helper\ShareDefaults;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Which share settings change for a given state (D7, D8).
 *
 * The rules are additive: a bundle is added and never removed, the platform
 * list is filled only when the site has none, and a copy-link choice the site
 * made is kept.
 */
#[Group('apex_builder')]
final class ShareDefaultsTest extends TestCase {

  /**
   * Cases: current settings, bundles to enable, expected changes.
   *
   * @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: array<string, mixed>}>
   *   The cases.
   */
  public static function cases(): array {
    $platforms = ['linkedin', 'facebook', 'twitter', 'email'];
    return [
      'fresh theme: everything unset' => [
        [],
        ['apex_article'],
        [
          'share__content_types_list' => ['apex_article'],
          'share__platforms_list' => $platforms,
          'share__copy_link_on' => TRUE,
        ],
      ],
      'unset keys are NULL' => [
        [
          'share__content_types_list' => NULL,
          'share__platforms_list' => NULL,
          'share__copy_link_on' => NULL,
        ],
        ['apex_event'],
        [
          'share__content_types_list' => ['apex_event'],
          'share__platforms_list' => $platforms,
          'share__copy_link_on' => TRUE,
        ],
      ],
      'site platforms are kept, bundle is appended after the site types' => [
        [
          'share__content_types_list' => ['page'],
          'share__platforms_list' => ['bluesky'],
          'share__copy_link_on' => FALSE,
        ],
        ['apex_article'],
        ['share__content_types_list' => ['page', 'apex_article']],
      ],
      'bundle already enabled: no change at all' => [
        [
          'share__content_types_list' => ['apex_article'],
          'share__platforms_list' => ['email'],
          'share__copy_link_on' => TRUE,
        ],
        ['apex_article'],
        [],
      ],
      'empty platforms but copy link switched off by the site: platforms set, copy link kept' => [
        [
          'share__content_types_list' => ['apex_article'],
          'share__platforms_list' => [],
          'share__copy_link_on' => FALSE,
        ],
        ['apex_article'],
        ['share__platforms_list' => $platforms],
      ],
      'several bundles, duplicates collapse, order kept' => [
        [
          'share__content_types_list' => ['apex_faq'],
          'share__platforms_list' => ['email'],
          'share__copy_link_on' => TRUE,
        ],
        ['apex_event', 'apex_faq', 'apex_event', 'apex_page'],
        ['share__content_types_list' => ['apex_faq', 'apex_event', 'apex_page']],
      ],
      'nothing to enable: nothing changes, even with empty platforms' => [
        [],
        [],
        [],
      ],
      'malformed stored values are treated as empty' => [
        [
          'share__content_types_list' => 'apex_article',
          'share__platforms_list' => 'email',
          'share__copy_link_on' => NULL,
        ],
        ['apex_page'],
        [
          'share__content_types_list' => ['apex_page'],
          'share__platforms_list' => $platforms,
          'share__copy_link_on' => TRUE,
        ],
      ],
    ];
  }

  /**
   * Each case yields exactly the expected changes.
   *
   * @param array<string, mixed> $current
   *   The current settings.
   * @param list<string> $bundles
   *   The bundles to enable.
   * @param array<string, mixed> $expected
   *   The expected changes.
   */
  #[DataProvider('cases')]
  public function testChanges(array $current, array $bundles, array $expected): void {
    $this->assertSame($expected, ShareDefaults::changes($current, $bundles));
  }

  /**
   * Applying the changes and asking again changes nothing (idempotent).
   */
  public function testSecondRunIsEmpty(): void {
    $bundles = ShareDefaults::SHARING_BUNDLES;
    $changes = ShareDefaults::changes([], $bundles);
    $this->assertSame([], ShareDefaults::changes($changes, $bundles));
  }

  /**
   * Every sharing bundle has its type module, and person is not among them.
   */
  public function testSharingBundlesMatchTypeModules(): void {
    $modules = dirname(__DIR__, 3) . '/modules';
    foreach (ShareDefaults::SHARING_BUNDLES as $bundle) {
      $this->assertStringStartsWith('apex_', $bundle);
      $this->assertDirectoryExists($modules . '/apex_builder_' . substr($bundle, 5), $bundle . ' has no type module');
    }
    $this->assertNotContains('apex_person', ShareDefaults::SHARING_BUNDLES);
    $this->assertSame(ShareDefaults::SHARING_BUNDLES, array_values(array_unique(ShareDefaults::SHARING_BUNDLES)));
  }

  /**
   * The platform ids are ones apex_share can build a link for.
   *
   * The module apex_share is the apex lane's and a separate project: the check
   * runs only where its share_urls.yml is next to this module (the apex
   * worktree).
   */
  public function testPlatformsExistInApexShare(): void {
    $file = dirname(__DIR__, 4) . '/apex/modules/apex_share/config/share_urls.yml';
    if (!is_file($file)) {
      $this->markTestSkipped('apex_share is not next to this module.');
    }
    preg_match_all('/^([a-z_]+):/m', (string) file_get_contents($file), $match);
    foreach (ShareDefaults::PLATFORMS as $platform) {
      $this->assertContains($platform, $match[1], $platform . ' is not a share_urls.yml platform');
    }
  }

}
