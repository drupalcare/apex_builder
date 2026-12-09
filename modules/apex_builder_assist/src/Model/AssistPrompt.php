<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Model;

/**
 * A system + user prompt pair ready for the AI gateway.
 */
final class AssistPrompt {

  /**
   * Constructs an AssistPrompt.
   *
   * @param string $system
   *   The system prompt that sets the writer's behavior.
   * @param string $user
   *   The user prompt describing the concrete writing task.
   */
  public function __construct(
    public readonly string $system,
    public readonly string $user,
  ) {}

}
