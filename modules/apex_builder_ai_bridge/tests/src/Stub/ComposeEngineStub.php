<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Stub;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Service\Compose\ComposeEngineInterface;
use Drupal\node\NodeInterface;

/**
 * Records what the tool asked the compose engine to do.
 *
 * The engine is stubbed and the validator is not: the validator is pure
 * apex_builder logic that drops an invented section type, while the engine
 * needs the whole apex_builder_landing_page stack, which is apex_builder's to
 * prove. This module decides three rules before the engine is called (new
 * node, unpublished, append FALSE); the stub captures the arguments so they
 * are asserted as facts.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ComposeEngineStub implements ComposeEngineInterface {

  /**
   * The node passed in, exactly as the tool built it.
   */
  public ?NodeInterface $received = NULL;

  /**
   * The spec passed in.
   */
  public ?PageSpec $spec = NULL;

  /**
   * Whether the tool asked to APPEND to an existing page.
   */
  public ?bool $append = NULL;

  /**
   * The exception to throw instead of composing, when set.
   */
  public ?\Throwable $failWith = NULL;

  /**
   * The lists the engine says it could not make.
   *
   * @var list<string>
   */
  public array $missing = [];

  /**
   * What the text-format preflight answers.
   */
  public bool $textFormatAvailable = TRUE;

  /**
   * {@inheritdoc}
   */
  public function compose(PageSpec $spec, NodeInterface $node, bool $append = FALSE): NodeInterface {
    $this->spec = $spec;
    $this->append = $append;

    if ($this->failWith !== NULL) {
      throw $this->failWith;
    }

    // Saved because the tool reports the new page's id.
    $node->save();
    $this->received = $node;

    return $node;
  }

  /**
   * {@inheritdoc}
   */
  public function missingLists(): array {
    return $this->missing;
  }

  /**
   * {@inheritdoc}
   */
  public function hasUsableTextFormat(): bool {
    return $this->textFormatAvailable;
  }

}
