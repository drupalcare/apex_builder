<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\GeneratableFieldKind;
use Drupal\apex_builder_assist\Model\GeneratableField;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\field\FieldConfigInterface;

/**
 * Derives the AI-fillable fields for a content type from its assist profile.
 *
 * Prose fields come from the profile today; taxonomy, image, and title kinds
 * join here as their fills are added, so the "Skip fields" control grows with
 * what the AI can actually do.
 */
final class GeneratableFieldsProvider implements GeneratableFieldsProviderInterface {

  /**
   * Constructs a GeneratableFieldsProvider.
   *
   * @param \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface $profileProvider
   *   Provides the content type's prose profile.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $fieldManager
   *   Resolves human field labels.
   */
  public function __construct(
    private readonly AssistProfileProviderInterface $profileProvider,
    private readonly EntityFieldManagerInterface $fieldManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function fields(string $bundle): array {
    $profile = $this->profileProvider->getProfile($bundle);
    if ($profile === NULL) {
      return [];
    }

    $definitions = $this->fieldManager->getFieldDefinitions('node', $bundle);

    $fields = [];
    // Title (a base field) — the AI writes it when the editor leaves it blank.
    $titleLabel = isset($definitions['title'])
      ? (string) $definitions['title']->getLabel()
      : 'Title';
    $fields[] = new GeneratableField('title', $titleLabel, GeneratableFieldKind::Title);

    foreach ($profile->assistableFields() as $name) {
      $label = isset($definitions[$name])
        ? (string) $definitions[$name]->getLabel()
        : $name;
      $fields[] = new GeneratableField($name, $label, GeneratableFieldKind::Prose);
    }

    // Taxonomy reference fields the AI can suggest terms for.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($definitions as $name => $definition) {
      if ($definition instanceof FieldConfigInterface
        && $definition->getType() === 'entity_reference'
        && $definition->getSetting('target_type') === 'taxonomy_term') {
        $fields[] = new GeneratableField(
          $name,
          (string) $definition->getLabel(),
          GeneratableFieldKind::Taxonomy,
        );
      }
    }

    // Image fields the AI fills with a placeholder.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($definitions as $name => $definition) {
      if ($definition instanceof FieldConfigInterface && $definition->getType() === 'image') {
        $fields[] = new GeneratableField(
          $name,
          (string) $definition->getLabel(),
          GeneratableFieldKind::Image,
        );
      }
    }

    return $fields;
  }

}
