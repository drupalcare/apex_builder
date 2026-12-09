<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Model;

use Drupal\apex_builder_assist\AssistOperation;

/**
 * An immutable request for one AI Assist action on one field.
 *
 * The form layer builds this from the node edit form; the assist service and
 * prompt builder consume it. Bundling the inputs keeps signatures stable as
 * more context is threaded through over time.
 */
final class AssistRequest {

  /**
   * Constructs an AssistRequest.
   *
   * @param string $bundle
   *   The node bundle machine name.
   * @param string $field
   *   The target field machine name.
   * @param \Drupal\apex_builder_assist\AssistOperation $operation
   *   The operation to perform.
   * @param string $title
   *   The node title, used as context (may be empty).
   * @param string $currentValue
   *   The field's current text, required for the Improve operation.
   * @param string $hint
   *   Optional free-text guidance from the editor.
   * @param array<string, string> $context
   *   Extra sibling context as human label => value (e.g. 'Role' => 'CEO').
   * @param string $tone
   *   Optional tone label (e.g. 'Warm & human'); empty means unspecified.
   * @param int $minWords
   *   Soft lower word target for open-ended body fields; 0 means none.
   * @param int $maxWords
   *   Soft upper word target for open-ended body fields; 0 means open-ended.
   * @param int $maxChars
   *   Hard character cap for limited fields (summary, meta); 0 means none.
   *   Output over this is trimmed to a full sentence by the assist service.
   */
  public function __construct(
    public readonly string $bundle,
    public readonly string $field,
    public readonly AssistOperation $operation,
    public readonly string $title = '',
    public readonly string $currentValue = '',
    public readonly string $hint = '',
    public readonly array $context = [],
    public readonly string $tone = '',
    public readonly int $minWords = 0,
    public readonly int $maxWords = 0,
    public readonly int $maxChars = 0,
  ) {}

}
