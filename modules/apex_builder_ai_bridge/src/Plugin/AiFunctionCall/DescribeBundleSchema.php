<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_builder_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reports one section bundle's fields, as the compose engine sees them.
 *
 * `apex_list_composable_sections` says which sections exist; this says what
 * one takes, which matters when a brief keeps producing sections that fail
 * validation.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:describe_bundle_schema',
  function_name: 'apex_describe_bundle_schema',
  name: 'Describe an APEX section bundle\'s fields',
  description: 'Shows the fields of one paragraph section bundle as the compose engine understands them, including which are AI-fillable. Use it when a composed page is missing something you expected, or to write a more precise brief.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_compose'],
  context_definitions: [
    'bundle' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Section bundle'),
      description: new TranslatableMarkup('A paragraph bundle machine name. Omit to list every exposed bundle.'),
      required: FALSE,
    ),
  ],
)]
final class DescribeBundleSchema extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;
  use SafeContextTrait;

  /**
   * Knows each exposed bundle's field schema.
   */
  protected BundleSchemaRegistryInterface $registry;

  /**
   * {@inheritdoc}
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
    $instance->registry = $container->get(BundleSchemaRegistryInterface::class);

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

    $wanted = $this->contextValue('bundle');
    $wanted = is_string($wanted) ? trim($wanted) : '';

    if ($wanted === '') {
      $rows = [];

      foreach ($this->registry->getExposedSchemas() as $name => $schema) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (is_string($name)) {
          $rows[] = sprintf('  %s — %s (%s)', $name, $schema->label, $schema->category);
        }
      }

      sort($rows);

      $this->setOutput($rows === []
        ? 'No section bundles are exposed to composition on this site.'
        : sprintf("%d section bundle(s) available:\n%s", count($rows), implode("\n", $rows)));

      return;
    }

    $schema = $this->registry->getSchema($wanted);

    if ($schema === NULL) {
      $this->setOutput(sprintf(
        'No section bundle "%s" is exposed on this site. Call this tool with '
        . 'no bundle to list the ones that are.',
        $wanted,
      ));

      return;
    }

    $lines = [
      sprintf('%s (%s) — %s', $schema->label, $schema->bundle, $schema->category),
    ];

    if ($schema->description !== '') {
      $lines[] = $schema->description;
    }

    $lines[] = 'Fields:';

    foreach ($schema->fields as $field) {
      // `role` is the compose engine's own vocabulary, reported verbatim.
      $line = sprintf('  %s — %s (%s)', $field->name, $field->label, $field->role->value);

      if ($field->childBundles !== []) {
        $line .= sprintf(' — holds: %s', implode(', ', $field->childBundles));
      }

      $lines[] = $line;
    }

    $this->setOutput(implode("\n", $lines));
  }

}
