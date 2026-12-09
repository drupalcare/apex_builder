<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\apex_builder\Helper\ShareEnabler;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Turns share on for the sharing types when apex_share is installed later (D7).
 *
 * The type modules enable their own bundle in hook_install. When apex_share is
 * installed after them there is nothing to hook into on their side, so this
 * class does the same for every sharing type already on the site.
 */
final class ApexBuilderShareHooks {

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly ShareEnabler $shareEnabler,
  ) {}

  /**
   * Enables share for the installed sharing types when apex_share arrives.
   *
   * @param list<string> $modules
   *   The modules just installed.
   * @param bool $is_syncing
   *   TRUE during a configuration import, which owns the settings itself.
   */
  #[Hook('modules_installed')]
  public function modulesInstalled(array $modules, bool $is_syncing): void {
    if (!$is_syncing && in_array('apex_share', $modules, TRUE)) {
      $this->shareEnabler->enableInstalled();
    }
  }

}
