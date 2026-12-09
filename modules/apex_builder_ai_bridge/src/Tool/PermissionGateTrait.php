<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Tool;

use Drupal\Core\Session\AccountInterface;

/**
 * The one permission check every APEX Builder AI tool refuses through.
 *
 * A declared second copy: `apex_ai_bridge` (project `apex`) ships an identical
 * trait. This module cannot use it, because depending on `apex_ai_bridge`
 * would breach the boundary that keeps `apex_builder` (its own drupal.org
 * project) installable alone. `SafeContextTrait` beside it is the same case.
 * Keep the two copies behaviorally identical; a change to one follows in the
 * other.
 *
 * A trait, not a base class: the seven tools extend contrib's
 * `FunctionCallBase` directly and inject different services.
 *
 * `refusedUnlessAnyOf()` exists because Drupal permissions do not nest:
 * `EditorSurface::isAvailable()` gates the editor chat on the assist
 * permission alone while the `apex_editor` agent calls all five read tools, so
 * a read gate names the view permission and the two spend permissions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait PermissionGateTrait {

  /**
   * The account the agent is acting as.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait, which
   * reassigns service properties on __wakeup().
   */
  protected AccountInterface $currentUser;

  /**
   * Refuses the call when the account lacks the permission.
   *
   * @param string $permission
   *   The permission to require.
   *
   * @return bool
   *   TRUE when the call was refused and output already set.
   */
  protected function refusedFor(string $permission): bool {
    if ($this->currentUser->hasPermission($permission)) {
      return FALSE;
    }

    $this->setOutput(sprintf(
      'You do not have the "%s" permission, so this cannot be done.',
      $permission,
    ));

    return TRUE;
  }

  /**
   * Refuses the call unless the account holds at least one of the permissions.
   *
   * For a read gate, where a narrow view permission and the broader spend
   * permissions must all open the same door. The refusal names every accepted
   * permission.
   *
   * @param list<string> $permissions
   *   The permissions, any one of which is sufficient. Order matters only for
   *   the message: name the one a site should normally grant first.
   *
   * @return bool
   *   TRUE when the call was refused and output already set.
   */
  protected function refusedUnlessAnyOf(array $permissions): bool {
    foreach ($permissions as $permission) {
      if ($this->currentUser->hasPermission($permission)) {
        return FALSE;
      }
    }

    $this->setOutput(sprintf(
      'This needs one of these permissions and you have none of them: %s. '
      . 'So this cannot be done.',
      implode(', ', array_map(
        static fn (string $permission): string => '"' . $permission . '"',
        $permissions,
      )),
    ));

    return TRUE;
  }

}
