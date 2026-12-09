<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Exception;

/**
 * Compose refused: a rich-text field has no format the account may use.
 *
 * Thrown before any paragraph is saved, so a refused compose leaves nothing
 * behind. The message carries only machine names, never content; the form UI
 * builds its own translated message from $bundle and $field.
 */
final class TextFormatRefusedException extends \RuntimeException {

  /**
   * Constructs a TextFormatRefusedException.
   *
   * @param string $bundle
   *   The paragraph bundle machine name.
   * @param string $field
   *   The text field machine name.
   */
  public function __construct(
    public readonly string $bundle,
    public readonly string $field,
  ) {
    parent::__construct(sprintf(
      'The "%s" field of the "%s" section allows no filtered text format the '
      . 'composing account may use, so nothing was built.',
      $field,
      $bundle,
    ));
  }

}
