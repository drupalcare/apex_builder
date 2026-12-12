<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Service\Chat;

use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Places the APEX Editor beside the fields it writes.
 *
 * Four gates: the widget is installed, the content type has a drafting
 * profile, the user may use AI assist, and the assistant exists. Any failure
 * renders nothing. The bundle gate asks apex_builder_assist rather than
 * keeping a list here.
 *
 * @package Drupal\apex_builder_ai_bridge\Service\Chat
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class EditorSurface implements EditorSurfaceInterface {

  /**
   * The assistant this surface places.
   */
  private const ASSISTANT_ID = 'apex_editor';

  /**
   * The chat block plugin, which belongs to ai_chatbot.
   */
  private const BLOCK_PLUGIN_ID = 'ai_chatbot_block';

  /**
   * Constructs an EditorSurface.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Used to check for ai_chatbot, which is not a dependency.
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   Builds the chat block.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the assistant to confirm it exists.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The permission check's subject.
   * @param \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface|null $profiles
   *   Says which bundles can be drafted for. NULL without apex_builder_assist.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly BlockManagerInterface $blockManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountInterface $currentUser,
    private readonly ?AssistProfileProviderInterface $profiles = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(string $bundle): bool {
    // ai_chatbot is optional: a site may want the tools without a chat widget.
    if (!$this->moduleHandler->moduleExists('ai_chatbot')) {
      return FALSE;
    }

    // A content type apex_builder_assist can draft for is one this chat is
    // useful on.
    if ($this->profiles === NULL || !$this->profiles->hasProfile($bundle)) {
      return FALSE;
    }

    // apex_builder_assist's own permission (`restrict access: true`),
    // unchanged.
    if (!$this->currentUser->hasPermission('use apex builder ai assist')) {
      return FALSE;
    }

    return $this->assistantExists();
  }

  /**
   * {@inheritdoc}
   */
  public function build(string $bundle): array {
    if (!$this->isAvailable($bundle)) {
      return [];
    }

    $assistant = $this->entityTypeManager
      ->getStorage('ai_assistant')
      ->load(self::ASSISTANT_ID);

    try {
      // Identity comes from the assistant: `#header` is
      // `configuration['label']` and `bot_name` otherwise falls back to
      // "Generic Chatbot".
      $block = $this->blockManager->createInstance(
        self::BLOCK_PLUGIN_ID,
        [
          'ai_assistant' => self::ASSISTANT_ID,
          'label' => $assistant?->label() ?? 'APEX Editor',
          'bot_name' => $assistant?->label() ?? 'APEX Editor',
          'first_message' => $this->firstMessage(),
        ],
      );
    }
    catch (\Throwable) {
      // The plugin belongs to a module this one does not depend on; render
      // nothing rather than a broken widget on every node form.
      return [];
    }

    $build = $block->build();

    return is_array($build) ? $build : [];
  }

  /**
   * The greeting the widget opens with.
   *
   * Written here because the assistant entity has no such property; the
   * greeting is a block setting (`first_message`).
   *
   * @return string
   *   The opening line.
   */
  private function firstMessage(): string {
    return 'Tell me what you are writing, or describe a page you want. Nothing I make is published.';
  }

  /**
   * Whether the shipped assistant is installed.
   *
   * A missing assistant would render a widget that errors on first use.
   *
   * @return bool
   *   TRUE when it exists.
   */
  private function assistantExists(): bool {
    if (!$this->entityTypeManager->hasDefinition('ai_assistant')) {
      return FALSE;
    }

    return $this->entityTypeManager
      ->getStorage('ai_assistant')
      ->load(self::ASSISTANT_ID) !== NULL;
  }

}
