<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Registry;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\BundleSchema;
use Drupal\apex_builder_compose\Model\FieldSchema;
use Drupal\apex_builder_compose\Placement;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\field\FieldConfigInterface;

/**
 * Auto-derives paragraph bundle schemas from live field definitions.
 */
final class BundleSchemaRegistry implements BundleSchemaRegistryInterface {

  /**
   * Field name prefix for styling fields that are not composable content.
   */
  private const STYLE_PREFIX = 'pb_display_';

  /**
   * Roles a bundle needs at least one of to be worth composing.
   */
  private const COMPOSABLE_ROLES = [
    FieldRole::Text,
    FieldRole::Link,
    FieldRole::Children,
  ];

  /**
   * Roles that are surfaced to the AI (content + image slots + containers).
   */
  private const SURFACED_ROLES = [
    FieldRole::Text,
    FieldRole::Link,
    FieldRole::Image,
    FieldRole::Children,
  ];

  /**
   * Constructs a BundleSchemaRegistry.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $fieldManager
   *   Reads live field definitions per bundle.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundleInfo
   *   Lists installed paragraph bundles and their labels.
   * @param \Drupal\apex_builder_compose\Service\Registry\FieldClassifierInterface $classifier
   *   Classifies each field into a composition role.
   * @param \Drupal\apex_builder_compose\Service\Registry\GuidanceProviderInterface $guidance
   *   Supplies editor descriptions, category, and expose flags.
   */
  public function __construct(
    private readonly EntityFieldManagerInterface $fieldManager,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
    private readonly FieldClassifierInterface $classifier,
    private readonly GuidanceProviderInterface $guidance,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getSchema(string $bundle): ?BundleSchema {
    $bundles = $this->bundleInfo->getBundleInfo('paragraph');
    if (!isset($bundles[$bundle])) {
      return NULL;
    }

    $guidance = $this->guidance->get($bundle);
    if ($guidance !== NULL && !$guidance->expose) {
      return NULL;
    }

    $fields = $this->buildFields($bundle, $guidance !== NULL ? $guidance->children : []);
    if (!$this->isComposable($fields)) {
      return NULL;
    }

    $label = isset($bundles[$bundle]['label'])
      ? (string) $bundles[$bundle]['label']
      : $bundle;
    $description = ($guidance !== NULL && $guidance->description !== NULL)
      ? $guidance->description
      : $label;
    $category = ($guidance !== NULL && $guidance->category !== NULL)
      ? $guidance->category
      : 'content';
    // Placement comes from the blueprint, else a name-based default: any
    // "*_section" bundle is child-only, everything else is top-level.
    $placement = ($guidance !== NULL && $guidance->placement !== NULL)
      ? $guidance->placement
      : (str_contains($bundle, 'section') ? Placement::Child : Placement::Top);

    return new BundleSchema($bundle, $label, $description, $category, $fields, $placement);
  }

  /**
   * {@inheritdoc}
   */
  public function getExposedSchemas(): array {
    $schemas = [];
    foreach (array_keys($this->bundleInfo->getBundleInfo('paragraph')) as $bundle) {
      $schema = $this->getSchema((string) $bundle);
      if ($schema !== NULL) {
        $schemas[$schema->bundle] = $schema;
      }
    }

    return $schemas;
  }

  /**
   * Builds the surfaced field schemas for a bundle.
   *
   * @param string $bundle
   *   The paragraph bundle machine name.
   * @param list<string> $freeContainerChildren
   *   Blueprint child bundles for a free container (whose field config allows
   *   any child); used when a container field declares no allowed bundles.
   *
   * @return list<\Drupal\apex_builder_compose\Model\FieldSchema>
   *   The surfaced fields (Text / Link / Image / Children).
   */
  private function buildFields(string $bundle, array $freeContainerChildren): array {
    $fields = [];
    $definitions = $this->fieldManager->getFieldDefinitions('paragraph', $bundle);

    // Keys are field machine names (typed array<string, …>); a key-type guard
    // would be dead code that PHPStan then rejects.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($definitions as $name => $definition) {
      if (!$definition instanceof FieldConfigInterface) {
        continue;
      }
      if (str_starts_with($name, self::STYLE_PREFIX)) {
        continue;
      }

      $targetType = $definition->getSetting('target_type');
      $role = $this->classifier->classify(
        $definition->getType(),
        is_string($targetType) ? $targetType : NULL,
      );
      if (!in_array($role, self::SURFACED_ROLES, TRUE)) {
        continue;
      }

      $fields[] = new FieldSchema(
        $name,
        (string) $definition->getLabel(),
        $role,
        $role === FieldRole::Children
          ? $this->childBundles($definition, $freeContainerChildren)
          : [],
      );
    }

    return $fields;
  }

  /**
   * Reads the allowed child bundles from a container field.
   *
   * @param \Drupal\field\FieldConfigInterface $definition
   *   The container field definition.
   * @param list<string> $fallback
   *   Blueprint children to use when the field declares no allowed bundles.
   *
   * @return list<string>
   *   The effective allowed child bundle machine names.
   */
  private function childBundles(FieldConfigInterface $definition, array $fallback): array {
    $handler = $definition->getSetting('handler_settings');
    $targets = is_array($handler) ? ($handler['target_bundles'] ?? NULL) : NULL;
    $configured = is_array($targets) ? array_map('strval', array_keys($targets)) : [];

    return $configured !== [] ? $configured : $fallback;
  }

  /**
   * Whether the fields make the bundle worth composing.
   *
   * @param list<\Drupal\apex_builder_compose\Model\FieldSchema> $fields
   *   The bundle's surfaced fields.
   *
   * @return bool
   *   TRUE when at least one field is fillable or a container.
   */
  private function isComposable(array $fields): bool {
    foreach ($fields as $field) {
      if (in_array($field->role, self::COMPOSABLE_ROLES, TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
