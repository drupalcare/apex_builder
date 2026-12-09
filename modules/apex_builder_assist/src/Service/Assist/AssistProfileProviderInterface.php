<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\Model\AssistProfile;

/**
 * Provides the AI Assist profile for an APEX Builder content type.
 */
interface AssistProfileProviderInterface {

  /**
   * Gets the assist profile for a node bundle.
   *
   * @param string $bundle
   *   The node bundle machine name.
   *
   * @return \Drupal\apex_builder_assist\Model\AssistProfile|null
   *   The profile, or NULL when the bundle has no assist profile.
   */
  public function getProfile(string $bundle): ?AssistProfile;

  /**
   * Whether a bundle has any AI-assistable fields.
   *
   * @param string $bundle
   *   The node bundle machine name.
   *
   * @return bool
   *   TRUE when an assist profile exists for the bundle.
   */
  public function hasProfile(string $bundle): bool;

}
