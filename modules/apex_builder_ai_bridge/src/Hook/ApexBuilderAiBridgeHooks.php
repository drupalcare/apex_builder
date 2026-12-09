<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Hook;

use Drupal\apex_builder_ai_bridge\Service\Chat\EditorSurfaceInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Puts the APEX Editor on the forms where content is written.
 *
 * A thin coordinator: it finds the bundle and hands off. Every decision about
 * whether the chat belongs lives in EditorSurface.
 *
 * @package Drupal\apex_builder_ai_bridge\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexBuilderAiBridgeHooks {

  /**
   * Constructs the hook coordinator.
   *
   * @param \Drupal\apex_builder_ai_bridge\Service\Chat\EditorSurfaceInterface $surface
   *   Decides whether the chat belongs on this form, and builds it.
   */
  public function __construct(
    private readonly EditorSurfaceInterface $surface,
  ) {}

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node_form.
   *
   * Covers add and edit for every content type in one place.
   *
   * @param array<string, mixed> $form
   *   The form being altered.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state, used to find which bundle is being edited.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(array &$form, FormStateInterface $formState): void {
    $formObject = $formState->getFormObject();

    // `FormInterface` has no getEntity(), and the form object need not be an
    // entity form.
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }

    $entity = $formObject->getEntity();

    if (!$entity instanceof NodeInterface) {
      return;
    }

    $chat = $this->surface->build($entity->bundle());

    if ($chat === []) {
      return;
    }

    $form['apex_editor_chat'] = $chat;

    // A high weight places it after the fields.
    $form['apex_editor_chat']['#weight'] = 500;

    // Permissions decide whether it appears; the route decides which bundle
    // it was built for, so a cached form is not served across content types.
    $form['apex_editor_chat']['#cache']['contexts'][] = 'user.permissions';
    $form['apex_editor_chat']['#cache']['contexts'][] = 'route';
  }

}
