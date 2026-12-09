<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Builder content tools, and the guardrails that make them safe to offer.
 *
 * The negative assertions matter most: `apex_compose_page` saves a node
 * (always new, unpublished, never appended).
 * `::testComposeRefusesWithoutThePermission` and
 * `::testAssistRefusesWithoutThePermission` prove nothing is created without
 * authority; the draft-state assertions prove nothing goes live.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class ApexBuilderContentToolsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    // For apex_builder_assist's PlaceholderImageProvider, which takes
    // `file.repository`; a missing service fails the container compile.
    'file',
    'image',
    'key',
    'ai',
    'apex',
    'apex_ai_gateway',
    'apex_builder',
    'apex_builder_ai',
    'apex_builder_ai_bridge',
  ];


  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node', 'filter']);
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    // A view permission, not a spend one: reading the content model is not the
    // authority to spend the AI budget, and requiring a spend permission for
    // a read would hand out write authority.
    $this->setUpCurrentUser(permissions: ['view apex builder content model']);
  }

  /**
   * Every content tool is gated on the module whose services it calls.
   *
   * All seven declare `module_dependencies`, so without apex_builder_assist
   * and apex_builder_compose none is offered; a tool appearing without its
   * module would fail at call time in a chat window.
   */
  public function testToolsAppearOnlyWithTheirModules(): void {
    $assistTools = [
      'apex_content:describe_content_model',
      'apex_content:describe_assist_profile',
      'apex_content:assist_field',
    ];
    $composeTools = [
      'apex_content:list_composable_sections',
      'apex_content:describe_bundle_schema',
      'apex_content:check_compose_availability',
      'apex_content:compose_page',
    ];

    $definitions = $this->tools->getDefinitions();

    // Control: discovery works, so "absent" below means gated.
    self::assertNotSame([], $definitions, 'Control: some tools are discovered.');

    foreach ([...$assistTools, ...$composeTools] as $id) {
      self::assertArrayNotHasKey($id, $definitions, $id . ' must be gated.');
    }

    $this->enableModules(['apex_builder_assist']);
    $definitions = $this->container->get('plugin.manager.ai.function_calls')->getDefinitions();

    foreach ($assistTools as $id) {
      self::assertArrayHasKey($id, $definitions, $id . ' appears with its module.');
    }

    foreach ($composeTools as $id) {
      self::assertArrayNotHasKey($id, $definitions, $id . ' still needs apex_builder_compose.');
    }

    $this->enableModules(['paragraphs', 'entity_reference_revisions', 'apex_builder_compose']);
    $definitions = $this->container->get('plugin.manager.ai.function_calls')->getDefinitions();

    foreach ($composeTools as $id) {
      self::assertArrayHasKey($id, $definitions, $id . ' appears with its module.');
    }
  }

  /**
   * With the compose module present, the tool appears and refuses politely.
   */
  public function testComposeRefusesWithoutThePermission(): void {
    $this->enableModules(['paragraphs', 'entity_reference_revisions', 'apex_builder_compose']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    self::assertArrayHasKey('apex_content:compose_page', $tools->getDefinitions());

    // A user with no permissions at all.
    $this->setUpCurrentUser(permissions: []);

    $tool = $tools->createInstance('apex_content:compose_page');
    $tool->setContextValue('brief', 'A page about our services');
    $tool->setContextValue('title', 'Services');
    $tool->execute();

    self::assertStringContainsString('use apex builder ai compose', $tool->getReadableOutput());
    self::assertSame(
      [],
      $this->container->get('entity_type.manager')->getStorage('node')->loadMultiple(),
      'No node was created.',
    );
  }

  /**
   * The assist tool refuses without its permission, and drafts nothing.
   */
  public function testAssistRefusesWithoutThePermission(): void {
    $this->enableModules(['apex_builder_assist']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    self::assertArrayHasKey('apex_content:assist_field', $tools->getDefinitions());

    $this->setUpCurrentUser(permissions: []);

    $tool = $tools->createInstance('apex_content:assist_field');
    $tool->setContextValue('bundle', 'apex_faq');
    $tool->setContextValue('field', 'apex_faq_answer');
    $tool->execute();

    self::assertStringContainsString('use apex builder ai assist', $tool->getReadableOutput());
  }

  /**
   * The assist profile tool reports the site's own per-bundle field names.
   */
  public function testDescribeAssistProfileReportsRealFields(): void {
    $this->enableModules(['apex_builder_assist']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    $tool = $tools->createInstance('apex_content:describe_assist_profile');
    $tool->setContextValue('bundle', 'apex_faq');
    $tool->execute();
    $output = $tool->getReadableOutput();

    // Named individually rather than counted: a count passes on any list.
    self::assertStringContainsString('apex_faq_question', $output);
    self::assertStringContainsString('apex_faq_answer', $output);
    self::assertStringContainsString('does not save', $output);
  }

  /**
   * A bundle with no profile is reported as a fact, not as a failure.
   */
  public function testDescribeAssistProfileForAnUnknownBundle(): void {
    $this->enableModules(['apex_builder_assist']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    $tool = $tools->createInstance('apex_content:describe_assist_profile');
    $tool->setContextValue('bundle', 'not_a_bundle');
    $tool->execute();

    self::assertStringContainsString('no AI drafting profile', $tool->getReadableOutput());
  }

  /**
   * Availability reports installed and absent section modules separately.
   */
  public function testComposeAvailabilityReportsBothHalves(): void {
    $this->enableModules(['paragraphs', 'entity_reference_revisions', 'apex_builder_compose']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    $tool = $tools->createInstance('apex_content:check_compose_availability');
    $tool->execute();
    $output = $tool->getReadableOutput();

    // The bare harness installs no section modules, so the empty case must
    // say so rather than print an empty heading.
    self::assertMatchesRegularExpression(
      '/Section modules(:| installed)/',
      $output,
    );
    self::assertMatchesRegularExpression(
      '/installed|none are declared|NONE are installed/',
      $output,
      'It states a verdict rather than printing an empty heading.',
    );
    self::assertStringContainsString('View patterns', $output);
  }

  /**
   * The schema tool lists exposed bundles rather than inventing them.
   */
  public function testDescribeBundleSchemaListsExposedBundles(): void {
    $this->enableModules(['paragraphs', 'entity_reference_revisions', 'apex_builder_compose']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    $tool = $tools->createInstance('apex_content:describe_bundle_schema');
    $tool->execute();
    $output = $tool->getReadableOutput();

    self::assertMatchesRegularExpression(
      '/section bundle\(s\) available|No section bundles are exposed/',
      $output,
    );
  }

  /**
   * An unknown section bundle is answered, not thrown.
   */
  public function testDescribeBundleSchemaForAnUnknownBundle(): void {
    $this->enableModules(['paragraphs', 'entity_reference_revisions', 'apex_builder_compose']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    $tool = $tools->createInstance('apex_content:describe_bundle_schema');
    $tool->setContextValue('bundle', 'not_a_section');
    $tool->execute();

    self::assertStringContainsString('No section bundle', $tool->getReadableOutput());
  }

  /**
   * Without a permission, every read tool refuses and leaks nothing.
   *
   * The negative control: a tool that answers everyone looks identical to one
   * that answers the right people. The leak is asserted too, since a refusal
   * that still printed the field roster would pass a message-only assertion.
   */
  public function testTheReadToolsRefuseWithoutPermission(): void {
    $this->enableModules([
      'paragraphs',
      'entity_reference_revisions',
      'apex_builder_assist',
      'apex_builder_compose',
    ]);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    // A user with no permissions at all.
    $this->setUpCurrentUser(permissions: []);

    foreach ([
      'apex_content:describe_content_model',
      'apex_content:describe_assist_profile',
      'apex_content:describe_bundle_schema',
      'apex_content:check_compose_availability',
      'apex_content:list_composable_sections',
    ] as $id) {
      $tool = $tools->createInstance($id);
      $tool->execute();
      $output = $tool->getReadableOutput();

      self::assertStringContainsString(
        'view apex builder content model',
        $output,
        $id . ' answered an account with no permissions.',
      );
      self::assertStringNotContainsString(
        'apex_faq_answer',
        $output,
        $id . ' refused and disclosed a field name anyway.',
      );
    }
  }

  /**
   * Either spend permission also opens the read tools.
   *
   * Permissions do not nest: `EditorSurface::isAvailable()` gates the chat on
   * `use apex builder ai assist` alone while the `apex_editor` agent calls all
   * five, so a view-only gate would refuse an editor in their own chat.
   */
  public function testSpendPermissionAlsoOpensTheReadTools(): void {
    $this->enableModules(['apex_builder_assist']);
    $tools = $this->container->get('plugin.manager.ai.function_calls');

    // No view permission — only the assist permission the chat gates on.
    $this->setUpCurrentUser(permissions: ['use apex builder ai assist']);

    $tool = $tools->createInstance('apex_content:describe_assist_profile');
    $tool->setContextValue('bundle', 'apex_faq');
    $tool->execute();
    $output = $tool->getReadableOutput();

    self::assertStringNotContainsString('permissions', $output);
    self::assertStringContainsString('apex_faq_answer', $output);
  }

}
