<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use Drupal\Tests\apex\Traits\NoUpdateHooksBeforeReleaseTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * APEX Builder ships no update path before its first release.
 *
 * The scan and its controls live in the parent's
 * NoUpdateHooksBeforeReleaseTrait (apex is a hard dependency, so its test
 * namespace is always autoloaded). Delete this test at the first tagged
 * release of drupal/apex_builder.
 */
#[Group('apex_builder')]
final class NoUpdateHooksBeforeReleaseTest extends TestCase {

  use NoUpdateHooksBeforeReleaseTrait;

  /**
   * Why the nine Sections post-updates are allowed before the first release.
   *
   * Owner, 2026-11-29: keep the per-type post-updates and exempt them from this
   * guard, so the sites built before Sections reached these types get the
   * field through drush updb.
   */
  private const SECTIONS_REASON = 'Adds the shared Sections field to sites built before it (owner, 2026-11-29).';

  /**
   * Nothing under modules/apex_builder declares an update hook.
   */
  public function testApexBuilderShipsNoUpdateHooks(): void {
    $this->assertShipsNoUpdateHooks(dirname(__DIR__, 3), 100, [
      'modules/apex_builder_announcement/apex_builder_announcement.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_article/apex_builder_article.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_case_study/apex_builder_case_study.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_event/apex_builder_event.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_location/apex_builder_location.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_page/apex_builder_page.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_person/apex_builder_person.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_resource/apex_builder_resource.post_update.php' => self::SECTIONS_REASON,
      'modules/apex_builder_service/apex_builder_service.post_update.php' => self::SECTIONS_REASON,
    ]);
  }

}
