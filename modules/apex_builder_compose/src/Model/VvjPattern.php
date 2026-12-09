<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Model;

/**
 * One VVJ Views pattern the AI can build a dynamic block from.
 */
final class VvjPattern {

  /**
   * Constructs a VvjPattern.
   *
   * @param string $id
   *   The pattern (module) machine name, e.g. 'vvja'.
   * @param string $label
   *   The human name, e.g. 'Accordion'.
   * @param string $purpose
   *   One line the AI reads to choose the right pattern.
   * @param string $styleId
   *   The Views style plugin id the factory activates, e.g. 'views_vvja'.
   * @param string|null $projectUrl
   *   The drupal.org project URL, for a pattern that is not installed.
   * @param bool $installed
   *   Whether the pattern's Views style plugin is available.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $label,
    public readonly string $purpose,
    public readonly string $styleId,
    public readonly ?string $projectUrl,
    public readonly bool $installed,
  ) {}

}
