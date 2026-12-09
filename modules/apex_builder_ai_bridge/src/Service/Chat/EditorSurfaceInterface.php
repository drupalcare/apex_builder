<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Service\Chat;

/**
 * Decides whether the APEX Editor belongs on a node form, and builds it.
 *
 * The node form, not a floating widget: apex_ai_bridge places the Designer on
 * every APEX page because appearance is site-wide, but writing happens on one
 * form next to the fields (where apex_builder_assist put its Assist button).
 * A second bubble would compete with the Designer's on every admin page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface EditorSurfaceInterface {

  /**
   * Whether the editor chat belongs on this bundle's form.
   *
   * @param string $bundle
   *   The node bundle being added or edited.
   *
   * @return bool
   *   TRUE when every gate passes.
   */
  public function isAvailable(string $bundle): bool;

  /**
   * The chat widget, or an empty array when it does not belong here.
   *
   * @param string $bundle
   *   The node bundle being added or edited.
   *
   * @return array<string, mixed>
   *   A render array, empty when unavailable.
   */
  public function build(string $bundle): array;

}
