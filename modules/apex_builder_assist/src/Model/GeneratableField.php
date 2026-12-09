<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Model;

use Drupal\apex_builder_assist\GeneratableFieldKind;

/**
 * One field AI Studio can fill, offered as a "skip" checkbox to the editor.
 */
final class GeneratableField {

  /**
   * Constructs a GeneratableField.
   *
   * @param string $name
   *   The field machine name.
   * @param string $label
   *   The human field label.
   * @param \Drupal\apex_builder_assist\GeneratableFieldKind $kind
   *   How the AI fills it (prose / taxonomy / image / title).
   */
  public function __construct(
    public readonly string $name,
    public readonly string $label,
    public readonly GeneratableFieldKind $kind,
  ) {}

}
