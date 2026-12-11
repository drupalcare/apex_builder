<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_assist\Model\AssistRequest;
use Drupal\apex_builder_assist\Service\Assist\AssistServiceInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drafts text for one content field, and hands it back rather than saving it.
 *
 * `AssistService::assist()` returns a string and saves nothing; the node form
 * writes it. This tool keeps that shape on purpose: writing straight into a
 * field has no undo behind it, so the AI produces and the person commits, as
 * in the existing Assist UI.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:assist_field',
  function_name: 'apex_assist_field',
  name: 'Draft text for an APEX Builder content field',
  description: 'Drafts or improves the text of one field on an APEX Builder content type and returns it for review. It does NOT save anything — tell the user to paste it in, or to use the Assist button on the node form. Call apex_describe_assist_profile first for the field names of that content type.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_assist'],
  context_definitions: [
    'bundle' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content type'),
      description: new TranslatableMarkup('A node bundle machine name such as apex_faq.'),
      required: TRUE,
    ),
    'field' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Field'),
      description: new TranslatableMarkup('The field machine name, from apex_describe_assist_profile.'),
      required: TRUE,
    ),
    'title' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Title'),
      description: new TranslatableMarkup('The title of the piece being written, for context.'),
      required: FALSE,
    ),
    'hint' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Hint'),
      description: new TranslatableMarkup('What the text should say or emphasize.'),
      required: FALSE,
    ),
    'current_value' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Existing text'),
      description: new TranslatableMarkup('Pass existing text to improve it rather than draft from scratch.'),
      required: FALSE,
    ),
    'tone' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Tone'),
      description: new TranslatableMarkup('Optional tone, e.g. plain, formal, warm.'),
      required: FALSE,
    ),
  ],
)]
final class AssistField extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * Builds the prompt, calls the provider, trims the reply.
   */
  protected AssistServiceInterface $assist;

  /**
   * The account the agent is acting as.
   */
  protected AccountInterface $currentUser;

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
    $instance->assist = $container->get(AssistServiceInterface::class);
    $instance->currentUser = $container->get('current_user');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // apex_builder_assist's own permission (`restrict access: true`),
    // unchanged.
    if (!$this->currentUser->hasPermission('use apex builder ai assist')) {
      $this->setOutput('You do not have the "use apex builder ai assist" permission.');

      return;
    }

    if (!$this->assist->isAvailable()) {
      $this->setOutput(
        'AI drafting is not available on this site: no AI provider is '
        . 'configured for APEX Builder.',
      );

      return;
    }

    $bundle = $this->string('bundle');
    $field = $this->string('field');

    if ($bundle === '' || $field === '') {
      $this->setOutput('Both a content type and a field name are required.');

      return;
    }

    $currentValue = $this->string('current_value');
    $operation = $currentValue === '' ? AssistOperation::Draft : AssistOperation::Improve;

    try {
      $text = $this->assist->assist(new AssistRequest(
        bundle: $bundle,
        field: $field,
        operation: $operation,
        title: $this->string('title'),
        currentValue: $currentValue,
        hint: $this->string('hint'),
        tone: $this->string('tone'),
      ));
    }
    catch (\Throwable $e) {
      // The service throws for an unassistable field, Improve with no text,
      // and provider failures; none should reach chat as a stack trace.
      $this->setOutput('The text could not be drafted: ' . $e->getMessage());

      return;
    }

    $this->setOutput(sprintf(
      "%s for %s.%s:\n\n%s\n\nThis has NOT been saved. Paste it in, or use "
      . 'the Assist button on the node form.',
      $operation === AssistOperation::Improve ? 'Improved text' : 'Draft',
      $bundle,
      $field,
      $text,
    ));
  }

  /**
   * A context value as a trimmed string.
   *
   * @param string $name
   *   The context name.
   *
   * @return string
   *   The value, or '' when absent.
   */
  private function string(string $name): string {
    $value = $this->contextValue($name);

    return is_string($value) ? trim($value) : '';
  }

}
