<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\FieldSchema;
use Drupal\apex_builder_compose\Placement;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;

/**
 * Builds the AI section-type catalog from the live bundle registry.
 */
final class ComposeCatalogBuilder implements ComposeCatalogBuilderInterface {

  /**
   * Constructs a ComposeCatalogBuilder.
   *
   * @param \Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface $registry
   *   Supplies the exposed, composable bundle schemas.
   */
  public function __construct(
    private readonly BundleSchemaRegistryInterface $registry,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(): string {
    $schemas = $this->registry->getExposedSchemas();
    if ($schemas === []) {
      return 'No section types are available on this site.';
    }

    $parents = $this->parentMap($schemas);

    $top = [];
    $child = [];
    foreach ($schemas as $schema) {
      if ($schema->placement === Placement::Child) {
        $child[] = $schema;
      }
      else {
        $top[] = $schema;
      }
    }

    $sections = ['PAGE SECTIONS — use these as top-level sections:'];
    foreach ($top as $schema) {
      $sections[] = $this->describeBundle($schema, []);
    }
    if ($child !== []) {
      $sections[] = 'CHILD SECTIONS — only nest these inside the parent shown, '
        . 'never at the top level:';
      foreach ($child as $schema) {
        $sections[] = $this->describeBundle($schema, $parents[$schema->bundle] ?? []);
      }
    }

    return implode("\n\n", $sections);
  }

  /**
   * Maps each child bundle to the containers that accept it.
   *
   * @param array<string, \Drupal\apex_builder_compose\Model\BundleSchema> $schemas
   *   The exposed schemas.
   *
   * @return array<string, list<string>>
   *   Child bundle machine name => the parent container bundles.
   */
  private function parentMap(array $schemas): array {
    $parents = [];
    foreach ($schemas as $schema) {
      foreach ($schema->fields as $field) {
        if ($field->role !== FieldRole::Children) {
          continue;
        }
        foreach ($field->childBundles as $child) {
          $parents[$child][] = $schema->bundle;
        }
      }
    }
    foreach ($parents as $child => $list) {
      $parents[$child] = array_values(array_unique($list));
    }

    return $parents;
  }

  /**
   * Describes one bundle: its id, meaning, writable fields, and containers.
   *
   * @param \Drupal\apex_builder_compose\Model\BundleSchema $schema
   *   The bundle schema.
   * @param list<string> $parents
   *   For a child-only bundle, the containers it may sit in; empty otherwise.
   *
   * @return string
   *   The catalog block for the bundle.
   */
  private function describeBundle(BundleSchema $schema, array $parents): string {
    $text = [];
    $containers = [];
    $media = [];
    foreach ($schema->fields as $field) {
      if ($field->role === FieldRole::Children) {
        $containers[] = $this->describeContainer($field);
      }
      elseif ($field->role === FieldRole::Image) {
        $media[] = $field->name;
      }
      else {
        $text[] = $field->name . ' (' . $field->label . ')';
      }
    }

    $block = sprintf(
      '- "%s" [%s]: %s',
      $schema->bundle,
      $schema->category,
      $schema->description,
    );
    if ($parents !== []) {
      $block .= "\n    only inside: " . implode(', ', $parents);
    }
    if ($text !== []) {
      $block .= "\n    text you write: " . implode(', ', $text);
    }
    if ($containers !== []) {
      $block .= "\n    nest sections in: " . implode('; ', $containers);
    }
    if ($media !== []) {
      $block .= "\n    media slots (leave empty, the editor adds these): "
        . implode(', ', $media);
    }

    return $block;
  }

  /**
   * Describes a container field and the child bundles it accepts.
   *
   * @param \Drupal\apex_builder_compose\Model\FieldSchema $field
   *   The container (Children) field schema.
   *
   * @return string
   *   The container description.
   */
  private function describeContainer(FieldSchema $field): string {
    $allowed = $field->childBundles === []
      ? 'any section type'
      : implode(', ', $field->childBundles);

    return $field->name . ' (child types: ' . $allowed . ')';
  }

}
