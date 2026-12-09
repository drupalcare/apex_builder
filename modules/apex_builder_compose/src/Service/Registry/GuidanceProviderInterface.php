<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Registry;

use Drupal\apex_builder_compose\Model\BundleGuidance;

/**
 * Provides the editor-authored guidance for a paragraph bundle.
 */
interface GuidanceProviderInterface {

  /**
   * Gets the guidance for a bundle, if any.
   *
   * @param string $bundle
   *   The paragraph bundle machine name.
   *
   * @return \Drupal\apex_builder_compose\Model\BundleGuidance|null
   *   The guidance, or NULL when the bundle has no entry.
   */
  public function get(string $bundle): ?BundleGuidance;

}
