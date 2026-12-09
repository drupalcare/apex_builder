<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_builder_compose\Service\Generate\ComposeCatalogBuilderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tells a model which section types a landing page may be built from.
 *
 * `ComposeCatalogBuilderInterface` already teaches the model what it may
 * build, derived from the live registry so it cannot drift from the
 * validator; the same text is the tool response. As a tool the model asks only
 * when composing, and can ask again after installed bundles change.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:list_composable_sections',
  function_name: 'apex_list_composable_sections',
  name: 'List composable section types',
  description: 'Lists every paragraph section type a landing page can be composed from on this site, with the fields each one accepts and which containers they nest into. Call this before proposing a page structure — the list depends on which modules the site has installed, so it cannot be assumed.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_compose'],
)]
final class ListComposableSections extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * The suite's own section catalog.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected ComposeCatalogBuilderInterface $catalogBuilder;

  /**
   * {@inheritdoc}
   *
   * Every parameter is documented: Drupal.Commenting rejects a partial list,
   * and PHPStan needs the shape on $configuration.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): static {
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('ai.context_definition_normalizer'),
      $container->get('plugin.manager.ai_data_type_converter'),
    );
    $instance->catalogBuilder = $container->get(ComposeCatalogBuilderInterface::class);

    $instance->currentUser = $container->get('current_user');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // A read gate: these five expose structure (field definitions, installed
    // content types, section modules on disk), never content. The two spend
    // permissions are accepted too, since permissions do not nest and
    // EditorSurface::isAvailable() gates the chat on the assist permission
    // alone while the apex_editor agent calls all five.
    if ($this->refusedUnlessAnyOf([
      'view apex builder content model',
      'use apex builder ai assist',
      'use apex builder ai compose',
    ])) {
      return;
    }

    // The catalog is token-frugal and readable by contract; pass it through.
    $this->setOutput($this->catalogBuilder->build());
  }

}
