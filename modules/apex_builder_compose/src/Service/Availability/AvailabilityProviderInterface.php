<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Availability;

/**
 * Reports which paragraph-bundle modules and VVJ patterns are available.
 *
 * Compose hard-depends on none of them. This provider discovers the paragraph
 * bundle suite at runtime (by package) and checks the curated VVJ pattern list,
 * so the panel can show the editor what is enabled and what to install.
 */
interface AvailabilityProviderInterface {

  /**
   * The paragraph-bundle modules discovered on the site, enabled or not.
   *
   * @return list<\Drupal\apex_builder_compose\Model\ModuleAvailability>
   *   One entry per paragraph-bundle module, sorted by label.
   */
  public function paragraphBundleModules(): array;

  /**
   * The VVJ pattern modules Compose knows about, enabled or not.
   *
   * @return list<\Drupal\apex_builder_compose\Model\ModuleAvailability>
   *   One entry per curated VVJ pattern, in registry order.
   */
  public function vvjPatterns(): array;

}
