<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Ajax;

use Drupal\Core\Ajax\CommandInterface;

/**
 * Ajax command that fills a content field with AI-generated text.
 *
 * The paired JS behavior writes the value into a live CKEditor 5 instance
 * when one is attached to the field, and otherwise into the plain input. This
 * avoids replacing the field's DOM, so no wrapper markup is needed and rich
 * text editors stay in sync.
 */
final class AssistFillCommand implements CommandInterface {

  /**
   * Constructs an AssistFillCommand.
   *
   * @param string $field
   *   The target field machine name.
   * @param string $value
   *   The generated text to place in the field.
   */
  public function __construct(
    private readonly string $field,
    private readonly string $value,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, string>
   *   The command payload consumed by the JS handler.
   */
  public function render(): array {
    return [
      'command' => 'apexBuilderAssistFill',
      'field' => $this->field,
      'value' => $this->value,
    ];
  }

}
