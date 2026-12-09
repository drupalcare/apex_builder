<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_builder_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Describes what APEX Builder's content types are for, field by field.
 *
 * `AssistProfileProvider` maps each bundle to a label and each prose field to
 * its role ("the challenge the client faced"), which is what a model needs to
 * know before drafting. `apex_landing_page` deliberately has no profile: it is
 * composed from paragraph sections by AI Compose, and the tool says so.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:describe_content_model',
  function_name: 'apex_describe_content_model',
  name: 'Describe the APEX Builder content model',
  description: 'Describes the APEX Builder content types on this site and, for each, which fields are worth drafting and what each field is for. Pass a bundle machine name for one type, or omit it to list them all. Call this before drafting content so field roles come from the site rather than from assumption.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_assist'],
  context_definitions: [
    'bundle' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content type'),
      description: new TranslatableMarkup('Optional. A node bundle machine name such as "apex_case_study". Omit to list every APEX Builder content type.'),
      required: FALSE,
    ),
  ],
)]
final class DescribeContentModel extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;
  use SafeContextTrait;

  /**
   * The suite's per-bundle field roles.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected AssistProfileProviderInterface $profileProvider;

  /**
   * Node bundle discovery.
   *
   * The profile provider has no "list all" method, so the bundle roster comes
   * from core.
   */
  protected EntityTypeBundleInfoInterface $bundleInfo;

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
    $instance->profileProvider = $container->get(AssistProfileProviderInterface::class);
    $instance->bundleInfo = $container->get('entity_type.bundle.info');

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

    $requested = $this->contextValue('bundle');

    if (is_string($requested) && $requested !== '') {
      $this->setOutput($this->describe($requested));

      return;
    }

    $blocks = [];

    foreach ($this->bundleInfo->getBundleInfo('node') as $bundle => $info) {
      // Keys are machine names by contract, but the array crosses a boundary.
      if (!is_string($bundle) || !str_starts_with($bundle, 'apex_')) {
        continue;
      }
      $blocks[] = $this->describe($bundle);
    }

    $this->setOutput(
      $blocks === []
        ? 'No APEX Builder content types are installed on this site.'
        : implode("\n\n", $blocks),
    );
  }

  /**
   * Describes one bundle.
   *
   * @param string $bundle
   *   The node bundle machine name.
   *
   * @return string
   *   One block of text.
   */
  private function describe(string $bundle): string {
    $profile = $this->profileProvider->getProfile($bundle);

    if ($profile === NULL) {
      return sprintf(
        '%s: no field-level drafting profile. Landing pages are composed from '
        . 'paragraph sections by AI Compose rather than drafted field by '
        . 'field — use apex_list_composable_sections for those.',
        $bundle,
      );
    }

    $lines = [sprintf('%s — %s', $bundle, $profile->label)];

    foreach ($profile->assistableFields() as $field) {
      $lines[] = '  ' . $field . ': ' . ($profile->fieldRole($field) ?? 'no stated role');
    }

    return implode("\n", $lines);
  }

}
