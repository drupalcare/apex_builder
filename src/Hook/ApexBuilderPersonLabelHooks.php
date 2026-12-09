<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\apex_builder\Helper\PersonLabel;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Prints a referenced person by short title wherever the family names one (D14).
 *
 * The author byline of the article, resource, case study and announcement, and
 * the announcement's contact, are entity_reference_label fields whose link text
 * is the person's full title. This swaps the text for the short title through
 * the one helper. Speakers, organizers and providers render the person's
 * compact display, which already prints the short title.
 */
final class ApexBuilderPersonLabelHooks {

  /**
   * The person reference fields printed as a label, by bundle.
   */
  public const FIELDS = [
    'apex_article' => ['apex_author'],
    'apex_resource' => ['apex_author'],
    'apex_case_study' => ['apex_author'],
    'apex_announcement' => ['apex_author', 'apex_announcement_contact'],
  ];

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly PersonLabel $personLabel,
  ) {}

  /**
   * Implements hook_node_view().
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, string $view_mode): void {
    if (!$entity instanceof NodeInterface) {
      return;
    }
    foreach (self::FIELDS[$entity->bundle()] ?? [] as $field) {
      $this->personLabel->applyToBuild($build, $entity, $field);
    }
  }

}
