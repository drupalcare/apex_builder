<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Compose;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Placement;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\apex_builder_compose\Service\Vvj\ViewSpecValidatorInterface;

/**
 * Validates raw AI page JSON against the bundle registry.
 */
final class SpecValidator implements SpecValidatorInterface {

  /**
   * Maximum top-level sections kept on a page.
   */
  private const MAX_SECTIONS = 30;

  /**
   * Maximum children kept in one container field.
   */
  private const MAX_CHILDREN = 24;

  /**
   * Maximum nesting depth of sections.
   */
  private const MAX_DEPTH = 5;

  /**
   * Maximum characters kept for one field value.
   */
  private const MAX_FIELD_LENGTH = 20000;

  /**
   * Constructs a SpecValidator.
   *
   * @param \Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface $registry
   *   The bundle schema registry used to validate bundles and fields.
   * @param \Drupal\apex_builder_compose\Service\Vvj\ViewSpecValidatorInterface $viewValidator
   *   Validates a dynamic section's view descriptor.
   */
  public function __construct(
    private readonly BundleSchemaRegistryInterface $registry,
    private readonly ViewSpecValidatorInterface $viewValidator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate(array $raw): PageSpec {
    $sections = $raw['sections'] ?? NULL;
    if (!is_array($sections)) {
      return new PageSpec();
    }

    return new PageSpec(
      $this->validateSections($sections, [], self::MAX_SECTIONS, 0),
    );
  }

  /**
   * Validates a list of sections.
   *
   * @param array<int|string, mixed> $rawSections
   *   The raw section list.
   * @param list<string> $allowedBundles
   *   Bundles permitted here; an empty list means any bundle.
   * @param int $max
   *   The maximum number of sections to keep.
   * @param int $depth
   *   The current nesting depth.
   *
   * @return list<\Drupal\apex_builder_compose\Model\SectionSpec>
   *   The valid sections, in order.
   */
  private function validateSections(array $rawSections, array $allowedBundles, int $max, int $depth): array {
    $sections = [];
    foreach ($rawSections as $raw) {
      if (count($sections) >= $max) {
        break;
      }
      $section = $this->validateSection($raw, $allowedBundles, $depth);
      if ($section !== NULL) {
        $sections[] = $section;
      }
    }

    return $sections;
  }

  /**
   * Validates one section against the registry.
   *
   * @param mixed $raw
   *   The raw section (expected to be an array).
   * @param list<string> $allowedBundles
   *   Bundles permitted here; empty means any bundle.
   * @param int $depth
   *   The current nesting depth.
   *
   * @return \Drupal\apex_builder_compose\Model\SectionSpec|null
   *   The valid section, or NULL when it must be dropped.
   */
  private function validateSection(mixed $raw, array $allowedBundles, int $depth): ?SectionSpec {
    if (!is_array($raw)) {
      return NULL;
    }
    $bundle = $raw['bundle'] ?? NULL;
    if (!is_string($bundle)) {
      return NULL;
    }
    if ($allowedBundles !== [] && !in_array($bundle, $allowedBundles, TRUE)) {
      return NULL;
    }
    $schema = $this->registry->getSchema($bundle);
    if ($schema === NULL) {
      return NULL;
    }
    // A child-only bundle (a *_section type) may never be a top-level section;
    // it only belongs inside its parent container.
    if ($depth === 0 && $schema->placement === Placement::Child) {
      return NULL;
    }

    $children = $depth < self::MAX_DEPTH
      ? $this->validateChildren($raw['children'] ?? NULL, $schema, $depth)
      : [];

    $view = isset($raw['view'])
      ? $this->viewValidator->validate($raw['view'])
      : NULL;

    return new SectionSpec(
      $bundle,
      $this->validateFields($raw['fields'] ?? NULL, $schema),
      $children,
      $view,
    );
  }

  /**
   * Keeps only known, fillable fields with sanitized string values.
   *
   * @param mixed $rawFields
   *   The raw fields map.
   * @param \Drupal\apex_builder_compose\Model\BundleSchema $schema
   *   The bundle schema.
   *
   * @return array<string, string>
   *   Field machine name => sanitized value.
   */
  private function validateFields(mixed $rawFields, BundleSchema $schema): array {
    if (!is_array($rawFields)) {
      return [];
    }

    $fillable = [];
    foreach ($schema->fields as $field) {
      if ($field->role === FieldRole::Text || $field->role === FieldRole::Link) {
        $fillable[$field->name] = TRUE;
      }
    }

    $fields = [];
    foreach ($rawFields as $name => $value) {
      if (!is_string($name) || !isset($fillable[$name])) {
        continue;
      }
      if (!is_string($value) && !is_int($value) && !is_float($value)) {
        continue;
      }
      $clean = trim((string) $value);
      if ($clean !== '') {
        $fields[$name] = mb_substr($clean, 0, self::MAX_FIELD_LENGTH);
      }
    }

    return $fields;
  }

  /**
   * Validates children keyed by container field.
   *
   * @param mixed $rawChildren
   *   The raw children map.
   * @param \Drupal\apex_builder_compose\Model\BundleSchema $schema
   *   The bundle schema.
   * @param int $depth
   *   The current nesting depth.
   *
   * @return array<string, list<\Drupal\apex_builder_compose\Model\SectionSpec>>
   *   Container field machine name => valid child sections.
   */
  private function validateChildren(mixed $rawChildren, BundleSchema $schema, int $depth): array {
    if (!is_array($rawChildren)) {
      return [];
    }

    $containers = [];
    foreach ($schema->fields as $field) {
      if ($field->role === FieldRole::Children) {
        $containers[$field->name] = $field->childBundles;
      }
    }

    $children = [];
    foreach ($rawChildren as $field => $list) {
      if (!is_string($field) || !isset($containers[$field]) || !is_array($list)) {
        continue;
      }
      $sections = $this->validateSections($list, $containers[$field], self::MAX_CHILDREN, $depth + 1);
      if ($sections !== []) {
        $children[$field] = $sections;
      }
    }

    return $children;
  }

}
