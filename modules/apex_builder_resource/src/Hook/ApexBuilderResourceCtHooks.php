<?php

declare(strict_types=1);

namespace Drupal\apex_builder_resource\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\node\NodeInterface;

/**
 * Family templates and style sheet of apex_resource.
 *
 * The parent picks `node--apex-ct--<mode>` for every styled type. This type
 * lists other fields, so it adds a more specific suggestion
 * (`node--apex-ct--<mode>--apex-resource`) after the parent's, and attaches
 * its own library on the node's render array so the CSS bubbles into Views
 * rows. All icons it uses are in the parent's icons/material folder.
 */
final class ApexBuilderResourceCtHooks {

  /**
   * The bundle this class serves.
   */
  private const BUNDLE = 'apex_resource';

  /**
   * Registers the four type templates (one theme hook implementation each).
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (ApexBuilderCtHooks::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_resource'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Adds the type suggestion after the parent's family suggestion.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter', order: new OrderAfter(modules: ['apex_builder']))]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if ($node instanceof NodeInterface && $node->bundle() === self::BUNDLE
      && in_array($mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_resource';
    }
  }

  /**
   * Attaches the type library to the node.
   *
   * @param array<string, mixed> $build
   *   The node's render array, by reference.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node.
   * @param \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display
   *   The display being used.
   * @param string $view_mode
   *   The view mode.
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($entity instanceof NodeInterface && $entity->bundle() === self::BUNDLE
      && in_array($view_mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_resource/ct';
    }
  }

  /**
   * Gives the full template the author parts, the file size and the comments.
   *
   * A referenced person rendered in its own compact mode would print an h3
   * inside the byline and break the heading order, so the label formatter keeps
   * the name and this adds the portrait and role (NEW 1b). The person's cache
   * metadata rides on both render arrays. The file size is printed beside the
   * download button; the file's own cache tags already bubble through the file
   * formatter. A comment-type field a site added is moved out of "more" so the
   * template prints it after (NEW 1c).
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface
      || $node->bundle() !== self::BUNDLE
      || ($variables['view_mode'] ?? '') !== 'full') {
      return;
    }
    $this->addAuthorParts($node, $variables);
    $this->addFileSize($node, $variables);
    foreach ($node->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() === 'comment' && isset($variables['content'][$name])) {
        $variables['apex_ct_comments'][$name] = $variables['content'][$name];
        unset($variables['content'][$name]);
      }
    }
  }

  /**
   * Adds the author's portrait and role to the template variables.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The resource.
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  private function addAuthorParts(NodeInterface $node, array &$variables): void {
    $person = $node->hasField('apex_author') ? $node->get('apex_author')->entity : NULL;
    if (!$person instanceof NodeInterface) {
      return;
    }
    $access = $person->access('view', NULL, TRUE);
    $metadata = CacheableMetadata::createFromObject($person)->merge(CacheableMetadata::createFromObject($access));
    if (!$access->isAllowed()) {
      return;
    }
    if ($person->hasField('apex_featured_image') && !$person->get('apex_featured_image')->isEmpty()) {
      $portrait = $person->get('apex_featured_image')->view([
        'type' => 'apex_responsive_image',
        'label' => 'hidden',
        'settings' => ['apex_responsive_image_mode' => 'apex_square', 'image_link' => ''],
      ]);
      $metadata->applyTo($portrait);
      $variables['apex_ct_author_portrait'] = $portrait;
    }
    if ($person->hasField('apex_person_role') && !$person->get('apex_person_role')->isEmpty()) {
      $role = ['#plain_text' => (string) $person->get('apex_person_role')->value];
      $metadata->applyTo($role);
      $variables['apex_ct_author_role'] = $role;
    }
  }

  /**
   * Adds the human-readable size of the downloadable file.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The resource.
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  private function addFileSize(NodeInterface $node, array &$variables): void {
    if (!$node->hasField('apex_resource_file') || $node->get('apex_resource_file')->isEmpty()) {
      return;
    }
    $file = $node->get('apex_resource_file')->entity;
    if ($file !== NULL && method_exists($file, 'getSize') && (int) $file->getSize() > 0) {
      $variables['apex_ct_file_size'] = (string) ByteSizeMarkup::create((int) $file->getSize());
    }
  }

}
