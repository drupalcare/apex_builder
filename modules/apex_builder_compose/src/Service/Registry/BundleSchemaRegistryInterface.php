<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Registry;

use Drupal\apex_builder_compose\Model\BundleSchema;

/**
 * Describes the installed paragraph bundles for AI composition.
 *
 * Structure is derived live from each bundle's field definitions (so it never
 * drifts and only ever describes bundles the site actually has), layered with
 * editor guidance.
 */
interface BundleSchemaRegistryInterface {

  /**
   * Gets the schema for one bundle.
   *
   * @param string $bundle
   *   The paragraph bundle machine name.
   *
   * @return \Drupal\apex_builder_compose\Model\BundleSchema|null
   *   The schema, or NULL when the bundle is absent, hidden, or not composable
   *   (has no AI-fillable or container fields).
   */
  public function getSchema(string $bundle): ?BundleSchema;

  /**
   * Gets the schemas for every composable, exposed bundle.
   *
   * @return array<string, \Drupal\apex_builder_compose\Model\BundleSchema>
   *   Schemas keyed by bundle machine name.
   */
  public function getExposedSchemas(): array;

}
