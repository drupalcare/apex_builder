<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Model;

/**
 * An immutable request to draft every AI field of a content type at once.
 *
 * Backs the AI Studio's "Generate this [content type]" action: one brief
 * produces all the prose fields together, so they read as a coherent whole.
 */
final class DocumentRequest {

  /**
   * Constructs a DocumentRequest.
   *
   * @param string $bundle
   *   The node bundle machine name.
   * @param string $brief
   *   The editor's free-text brief (may be empty).
   * @param string $tone
   *   Optional tone label.
   * @param string $title
   *   The node title, used as context (may be empty).
   * @param array<string, array{minWords?: int, maxWords?: int, maxChars?: int}> $fieldConstraints
   *   Optional per-field length constraints, keyed by field machine name.
   *   maxChars is a hard cap (trimmed); minWords/maxWords is a soft range.
   * @param list<string> $excludedFields
   *   Field machine names the editor chose to skip; never generated.
   * @param bool $generateTitle
   *   Whether the AI should also write the node title.
   */
  public function __construct(
    public readonly string $bundle,
    public readonly string $brief = '',
    public readonly string $tone = '',
    public readonly string $title = '',
    public readonly array $fieldConstraints = [],
    public readonly array $excludedFields = [],
    public readonly bool $generateTitle = FALSE,
  ) {}

}
