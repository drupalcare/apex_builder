<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Compose;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\node\NodeInterface;

/**
 * Builds a paragraph tree from a validated page spec onto a landing page.
 */
interface ComposeEngineInterface {

  /**
   * Composes a page spec into the node's sections field.
   *
   * @param \Drupal\apex_builder_compose\Model\PageSpec $spec
   *   The validated page spec.
   * @param \Drupal\node\NodeInterface $node
   *   The landing-page node (new or existing).
   * @param bool $append
   *   TRUE to add the sections after any existing ones; FALSE to replace them.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   *
   * @throws \InvalidArgumentException
   *   When the node has no sections field to compose into.
   * @throws \Drupal\apex_builder_compose\Exception\TextFormatRefusedException
   *   When a rich-text field allows no filtered format the composing account
   *   may use. Thrown before anything is saved.
   */
  public function compose(PageSpec $spec, NodeInterface $node, bool $append = FALSE): NodeInterface;

  /**
   * Whether the composing account may use any filtered text format at all.
   *
   * A preflight for callers about to spend AI credit: when this is FALSE,
   * every compose with rich text would be refused. TRUE does not promise
   * success, since a field's allowed formats are only known once there is a
   * spec; compose() still checks those.
   *
   * @return bool
   *   TRUE when at least one filtered format is usable.
   */
  public function hasUsableTextFormat(): bool;

}
