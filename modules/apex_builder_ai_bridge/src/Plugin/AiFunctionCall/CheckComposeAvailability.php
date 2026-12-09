<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_builder_compose\Service\Availability\AvailabilityProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Says what this site can actually compose with before anything is attempted.
 *
 * A brief asking for a section whose module is absent yields a page with that
 * section silently missing; asking first turns that into a sentence.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:check_compose_availability',
  function_name: 'apex_check_compose_availability',
  name: 'Check what APEX Builder can compose on this site',
  description: 'Reports which paragraph section modules and view patterns are installed, so a brief can ask for things that exist. Call this before composing a page if the user wants something specific.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_compose'],
)]
final class CheckComposeAvailability extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * Knows which section modules and patterns are installed.
   */
  protected AvailabilityProviderInterface $availability;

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
    $instance->availability = $container->get(AvailabilityProviderInterface::class);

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

    $lines = [];
    $lines[] = $this->summarize(
      'Section modules',
      $this->availability->paragraphBundleModules(),
    );
    $lines[] = $this->summarize(
      'View patterns',
      $this->availability->vvjPatterns(),
    );

    $this->setOutput(implode("\n", $lines));
  }

  /**
   * Splits one availability list into what is enabled and what is not.
   *
   * Both halves are reported: what is missing explains why a brief did not
   * produce what was asked, since an uninstalled section never appears and
   * raises no error.
   *
   * @param string $heading
   *   What this list is.
   * @param list<\Drupal\apex_builder_compose\Model\ModuleAvailability> $entries
   *   The availability entries.
   *
   * @return string
   *   The readable account.
   */
  private function summarize(string $heading, array $entries): string {
    $enabled = [];
    $absent = [];

    foreach ($entries as $entry) {
      $label = sprintf('%s (%s)', $entry->label, $entry->machineName);

      if ($entry->enabled) {
        $enabled[] = $label;
      }
      else {
        $absent[] = $label;
      }
    }

    if ($enabled === [] && $absent === []) {
      return $heading . ': none are declared on this site.';
    }

    $out = $enabled === []
      ? $heading . ': NONE are installed, so none can be used.'
      : sprintf("%s installed (%d):\n  %s", $heading, count($enabled), implode("\n  ", $enabled));

    if ($absent !== []) {
      $out .= sprintf(
        "\n%s available but NOT installed (%d) — do not promise these:\n  %s",
        $heading,
        count($absent),
        implode("\n  ", $absent),
      );
    }

    return $out;
  }

}
