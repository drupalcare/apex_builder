<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_builder_ai\Exception\AiGatewayException;
use Drupal\apex_builder_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_builder_compose\Exception\PageRefusedException;
use Drupal\apex_builder_compose\Exception\TextFormatRefusedException;
use Drupal\apex_builder_compose\Service\Compose\ComposeEngineInterface;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;
use Drupal\apex_builder_compose\Service\Generate\SpecGeneratorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds a landing page from a description — always as a new unpublished draft.
 *
 * `ComposeEngine::compose()` saves a node, so three boundaries hold:
 *
 * 1. A new node every time, never into an existing page (which could replace
 *    hand-built sections with no record of them).
 * 2. Unpublished every time. The engine enforces it, also under a Content
 *    Moderation workflow that starts published.
 * 3. Never `$append`, which only means anything against an existing page.
 *
 * Undo is then deleting the draft. Widening any of the three needs a real
 * undo behind it first.
 *
 * @package Drupal\apex_builder_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_content:compose_page',
  function_name: 'apex_compose_page',
  name: 'Compose a new APEX landing page from a description',
  description: 'Builds a NEW landing page from a plain-language brief, assembled from the paragraph sections this site has. It is always created unpublished as a draft and never modifies an existing page. Tell the user it is a draft and where to review it. Call apex_list_composable_sections first if you want to know what sections are available.',
  group: 'apex_content',
  module_dependencies: ['apex_builder_compose', 'node'],
  context_definitions: [
    'brief' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Brief'),
      description: new TranslatableMarkup('What the page should contain, in plain language.'),
      required: TRUE,
    ),
    'title' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Page title'),
      description: new TranslatableMarkup('The title for the new page.'),
      required: TRUE,
    ),
  ],
)]
final class ComposePage extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * The landing-page bundle this tool creates.
   *
   * Named rather than discovered: `ComposeEngine` composes into the
   * `apex_sections` field, which apex_builder ships on this bundle.
   */
  private const BUNDLE = 'apex_landing_page';

  /**
   * Turns a brief into an untrusted page plan.
   */
  protected SpecGeneratorInterface $specGenerator;

  /**
   * Turns that plan into a validated spec, discarding what is not real.
   */
  protected SpecValidatorInterface $specValidator;

  /**
   * Assembles the sections onto the node and saves it.
   */
  protected ComposeEngineInterface $composeEngine;

  /**
   * Creates the draft node.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The account the agent is acting as, and the draft's author.
   */
  protected AccountInterface $currentUser;

  /**
   * Receives failure detail, which never goes back to the model.
   */
  protected LoggerInterface $logger;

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
    $instance->specGenerator = $container->get(SpecGeneratorInterface::class);
    $instance->specValidator = $container->get(SpecValidatorInterface::class);
    $instance->composeEngine = $container->get(ComposeEngineInterface::class);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->currentUser = $container->get('current_user');
    $instance->logger = $container->get('logger.factory')->get('apex_builder_ai_bridge');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    if (!$this->currentUser->hasPermission('use apex builder ai compose')) {
      $this->setOutput('You do not have the "use apex builder ai compose" permission.');

      return;
    }

    // Node access as well as the compose permission: may they use AI
    // composition, and may they create this content type.
    $storage = $this->entityTypeManager->getStorage('node');
    $access = $this->entityTypeManager
      ->getAccessControlHandler('node')
      ->createAccess(self::BUNDLE, $this->currentUser);

    if (!$access) {
      $this->setOutput(sprintf(
        'You do not have permission to create %s content.',
        self::BUNDLE,
      ));

      return;
    }

    if (!$this->specGenerator->isAvailable()) {
      $this->setOutput(
        'Page composition is not available: no AI provider is configured for '
        . 'APEX Builder.',
      );

      return;
    }

    // Checked before generating, so no AI credit is spent on a page that
    // could never be stored. Field-level allowed formats are only known once
    // there is a plan, so compose() still checks those.
    if (!$this->composeEngine->hasUsableTextFormat()) {
      $this->setOutput(
        'You may not use any filtered text format, so a page cannot be '
        . 'composed for you. Ask a site administrator for access to one.',
      );

      return;
    }

    $brief = $this->string('brief');
    $title = $this->string('title');

    if ($brief === '' || $title === '') {
      $this->setOutput('Both a brief and a page title are required.');

      return;
    }

    try {
      $raw = $this->specGenerator->generate($brief);
    }
    catch (\Throwable $e) {
      // The raw detail can carry provider or database text: log it, and
      // answer with the categorized message the form path shows.
      $this->logFailure('generate', $e);
      $this->setOutput('The page plan could not be generated. ' . (
        $e instanceof AiGatewayException
          ? $e->category->userMessage()
          : 'Try again in a moment.'
      ));

      return;
    }

    // The generator's return is still untrusted; the validator stops a
    // model's invented section type reaching the engine.
    $spec = $this->specValidator->validate($raw);

    if ($spec->sections === []) {
      $this->setOutput(
        'The plan contained no sections this site can actually build. Call '
        . 'apex_list_composable_sections to see what is available, and try a '
        . 'brief that asks for those.',
      );

      return;
    }

    $node = $storage->create([
      'type' => self::BUNDLE,
      'title' => $title,
      // Always unpublished; not configurable.
      'status' => 0,
      'uid' => $this->currentUser->id(),
    ]);

    try {
      // FALSE: append only means something against an existing page.
      $composed = $this->composeEngine->compose($spec, $node, FALSE);
    }
    catch (TextFormatRefusedException $e) {
      // A permission gap, not a failure: nothing was saved, and retrying will
      // not help. Machine names only, as in the form path.
      $this->setOutput(sprintf(
        'The page was not built: the "%s" field of the "%s" section allows no '
        . 'text format you may use. Ask a site administrator for access to one '
        . 'of the formats that field allows.',
        $e->field,
        $e->bundle,
      ));

      return;
    }
    catch (PageRefusedException) {
      // A new page is refused for one reason only: this account may not use
      // the draft state of the site's workflow.
      $this->setOutput(
        'The page was not built: you may not save it as a draft, and a composed '
        . 'page is never published directly. Ask a site administrator for '
        . 'permission to create drafts.',
      );

      return;
    }
    catch (\Throwable $e) {
      // E.g. the bundle has no sections field (the site lacks
      // apex_builder_landing_page), or a storage error. The detail is logged,
      // never returned to the model.
      $this->logFailure('compose', $e);
      $this->setOutput(
        'The page could not be composed on this site. Retrying will not help; '
        . 'a site administrator can find the reason in the site log.',
      );

      return;
    }

    $missing = $this->composeEngine->missingLists();
    // Creating pages does not include editing or deleting them.
    $review = $composed->access('update', $this->currentUser)
      ? 'Review it at /node/%s/edit. Someone who may publish it can do so there.'
      : 'It is node %s. You may not edit it: ask someone who may edit and publish it to finish it.';
    $undo = $composed->access('delete', $this->currentUser)
      ? 'To undo this, delete that draft.'
      : 'To undo this, ask someone who may delete that draft.';

    $this->setOutput(sprintf(
      "Created the draft landing page \"%s\" with %d section(s).\n"
      . "It is UNPUBLISHED: visitors cannot see it.\n"
      . $review . "\n" . $undo . ' Composing does not change any existing page.',
      $title,
      count($spec->sections),
      (string) $composed->id(),
    ) . ($missing === [] ? '' : sprintf(
      "\nThese lists could not be made, so their sections are empty: %s. The "
      . 'View with the machine name in brackets may be disabled or may have lost '
      . 'its block display; a site administrator can check it.',
      implode(', ', $missing),
    )));
  }

  /**
   * Logs a failure's detail, which is never returned to the model.
   *
   * @param string $stage
   *   Which step failed: 'generate' or 'compose'.
   * @param \Throwable $e
   *   The caught error.
   */
  private function logFailure(string $stage, \Throwable $e): void {
    $this->logger->error('Compose page tool: @stage failed: @detail', [
      '@stage' => $stage,
      '@detail' => $e instanceof AiGatewayException
        ? ($e->getPrevious()?->getMessage() ?? $e->getMessage())
        : $e->getMessage(),
    ]);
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
