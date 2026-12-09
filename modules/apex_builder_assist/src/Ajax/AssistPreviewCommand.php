<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Ajax;

use Drupal\Core\Ajax\CommandInterface;

/**
 * Ajax command carrying a generated draft for the AI Studio preview.
 *
 * The paired JS renders the fields in an in-panel preview so the editor can
 * review them and choose Accept (apply to the form) or Regenerate — nothing is
 * written to the form until Accept.
 */
final class AssistPreviewCommand implements CommandInterface {

  /**
   * Constructs an AssistPreviewCommand.
   *
   * @param array<string, array{label: string, text: string}> $fields
   *   The drafted fields keyed by machine name, each with a display label and
   *   the generated text.
   * @param array<string, array{label: string, terms: list<array{id: int, name: string}>}> $taxonomy
   *   Suggested taxonomy terms keyed by field machine name.
   */
  public function __construct(
    private readonly array $fields,
    private readonly array $taxonomy = [],
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array{command: string, fields: array<string, array{label: string, text: string}>, taxonomy: array<string, array{label: string, terms: list<array{id: int, name: string}>}>}
   *   The command payload consumed by the JS handler.
   */
  public function render(): array {
    return [
      'command' => 'apexBuilderAssistPreview',
      'fields' => $this->fields,
      'taxonomy' => $this->taxonomy,
    ];
  }

}
