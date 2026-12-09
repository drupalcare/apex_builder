<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Attaches the layout-only admin CSS to APEX Builder content-type forms.
 *
 * The style sheet lays out fields within their field_group sections; it is
 * attached only where those groups exist (an APEX Builder content type), so it
 * never touches other node forms or the front end.
 */
final class ApexBuilderAdminFormsHooks {

  /**
   * Constructs an ApexBuilderAdminFormsHooks.
   *
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface $displayRepository
   *   Reads the form display to detect the APEX Builder field groups.
   */
  public function __construct(
    private readonly EntityDisplayRepositoryInterface $displayRepository,
  ) {}

  /**
   * Attaches the admin-forms layout library when the form uses APEX groups.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_node_form_alter')]
  public function nodeFormAlter(array &$form, FormStateInterface $form_state): void {
    $formObject = $form_state->getFormObject();
    $node = $formObject instanceof EntityFormInterface ? $formObject->getEntity() : NULL;
    if (!$node instanceof NodeInterface) {
      return;
    }

    $display = $this->displayRepository->getFormDisplay('node', $node->bundle());
    foreach ($display->getThirdPartySettings('field_group') as $group) {
      $classes = is_array($group) ? ($group['format_settings']['classes'] ?? '') : '';
      if (is_string($classes) && str_contains($classes, 'apex-admin-group')) {
        $form['#attached']['library'][] = 'apex_builder/admin_forms';
        return;
      }
    }
  }

}
