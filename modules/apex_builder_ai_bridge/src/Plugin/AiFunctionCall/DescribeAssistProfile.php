<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_builder_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Exposes the per-content-type drafting profiles APEX Builder already carries.
 *
 * `AssistProfileProvider` names each bundle's own draftable fields
 * (apex_case_study: challenge, approach, results, metrics; apex_faq: question,
 * answer, meta description); without it a model would invent field names. It
 * reads only.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:describe_assist_profile',
  function_name: 'apex_describe_assist_profile',
  name: 'Describe an APEX Builder content type\'s drafting profile',
  description: 'Shows which fields of one APEX Builder content type can be drafted with AI, as the site itself defines them. Call this before offering to write anything for a content type — the field names are specific to each bundle and cannot be guessed.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_assist'],
  context_definitions: [
    'bundle' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content type'),
      description: new TranslatableMarkup('A node bundle machine name such as apex_case_study.'),
      required: TRUE,
    ),
  ],
)]
final class DescribeAssistProfile extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;
  use SafeContextTrait;

  /**
   * Holds one profile per Builder bundle.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected AssistProfileProviderInterface $profiles;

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
    $instance->profiles = $container->get(AssistProfileProviderInterface::class);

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

    $bundle = $this->contextValue('bundle');
    $bundle = is_string($bundle) ? trim($bundle) : '';

    if ($bundle === '') {
      $this->setOutput('A content type machine name is required, e.g. apex_case_study.');

      return;
    }

    $profile = $this->profiles->getProfile($bundle);

    if ($profile === NULL) {
      // A fact about this site, not an error: many bundles have no profile,
      // and a model told "failed" would retry.
      $this->setOutput(sprintf(
        'The content type "%s" has no AI drafting profile on this site, so '
        . 'there are no fields defined as draftable for it.',
        $bundle,
      ));

      return;
    }

    $lines = [sprintf('%s (%s) — draftable fields:', $profile->label, $profile->bundle)];

    foreach ($profile->fields as $name => $description) {
      // `fields` maps machine name to description; guard the key.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($name)) {
        continue;
      }

      $lines[] = $description === ''
        ? '  ' . $name
        : sprintf('  %s — %s', $name, $description);
    }

    if ($profile->bodyField !== NULL) {
      $lines[] = sprintf('Main body field: %s', $profile->bodyField);
    }

    $lines[] = 'Use apex_assist_field to draft any of these. It returns the '
      . 'text for the person to review — it does not save anything.';

    $this->setOutput(implode("\n", $lines));
  }

}
