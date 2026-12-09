<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

/**
 * One installable capability (a paragraph-bundle module or a VVJ pattern).
 *
 * Compose depends on none of these modules; it discovers them at runtime and
 * reports whether each is enabled, so the editor can see — and enable — what
 * they need without Compose forcing a dependency.
 */
final class ModuleAvailability {

  /**
   * Constructs a ModuleAvailability.
   *
   * @param string $machineName
   *   The module machine name.
   * @param string $label
   *   The human module name.
   * @param string $description
   *   A one-line description of what it provides.
   * @param bool $enabled
   *   Whether the module is installed and enabled.
   * @param string|null $projectUrl
   *   The drupal.org project URL for a disabled module the user must fetch, or
   *   NULL when the module is part of an already-present suite.
   */
  public function __construct(
    public readonly string $machineName,
    public readonly string $label,
    public readonly string $description,
    public readonly bool $enabled,
    public readonly ?string $projectUrl = NULL,
  ) {}

}
