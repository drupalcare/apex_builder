<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Availability;

/**
 * Renders the collapsed "what you can build" panel for the AI Composer.
 */
interface AvailabilityPanelBuilderInterface {

  /**
   * Builds the availability panel render array.
   *
   * @return array<string, mixed>
   *   A collapsed details render array listing paragraph-bundle modules and
   *   VVJ patterns with their enabled/disabled status.
   */
  public function build(): array;

}
