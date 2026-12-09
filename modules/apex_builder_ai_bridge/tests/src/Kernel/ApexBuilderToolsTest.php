<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The content-model tools answer from the suite's own services.
 *
 * A bundle with no drafting profile must be reported as a routing decision,
 * not a blank: `apex_landing_page` has none on purpose (AI Compose builds it
 * from sections), and silence would read to a model as "no fields".
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class ApexBuilderToolsTest extends KernelTestBase {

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
    'node',
    'text',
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
    'apex_builder_assist',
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
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    // A view permission, not a spend one: reading the content model is not
    // the authority to spend the AI budget.
    $this->setUpCurrentUser(permissions: ['view apex builder content model']);
  }

  /**
   * The content tool is discovered and filed under its own group.
   */
  public function testTheToolAndGroupAreRegistered(): void {
    self::assertArrayHasKey(
      'apex_content:describe_content_model',
      $this->tools->getDefinitions(),
    );

    self::assertArrayHasKey(
      'apex_content',
      $this->container
        ->get('plugin.manager.ai.function_groups')
        ->getDefinitions(),
    );
  }

  /**
   * The compose tool is absent while apex_builder_compose is not installed.
   *
   * The `module_dependencies` filter in FunctionCallPluginManager. The control
   * is a tool from the same module being present, so the absence is the
   * filter and not a discovery failure.
   */
  public function testTheComposeToolIsFilteredOutWhenItsModuleIsAbsent(): void {
    $definitions = $this->tools->getDefinitions();

    self::assertArrayHasKey(
      'apex_content:describe_content_model',
      $definitions,
      'Control: this module\'s other tool IS discovered.',
    );
    self::assertArrayNotHasKey(
      'apex_content:list_composable_sections',
      $definitions,
    );
  }

  /**
   * The tool reports a bundle's real field roles.
   */
  public function testItDescribesFieldRolesForOneBundle(): void {
    $output = $this->runTool('apex_content:describe_content_model', 'apex_case_study');

    self::assertStringContainsString('a client case study', $output);
    self::assertStringContainsString('apex_case_study_challenge', $output);
    self::assertStringContainsString('the challenge the client faced', $output);
  }

  /**
   * A bundle with no profile is routed, not left blank.
   */
  public function testTheLandingPageGapIsExplainedRatherThanEmpty(): void {
    $output = $this->runTool('apex_content:describe_content_model', 'apex_landing_page');

    self::assertStringContainsString('no field-level drafting profile', $output);
    self::assertStringContainsString('apex_list_composable_sections', $output);
  }

  /**
   * Runs one tool with a bundle argument.
   *
   * Named runTool() and not run(): TestCase::run() is final.
   *
   * @param string $id
   *   The tool plugin id.
   * @param string $bundle
   *   The bundle to describe.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id, string $bundle): string {
    $tool = $this->tools->createInstance($id);
    $tool->setContextValue('bundle', $bundle);
    $tool->execute();

    return $tool->getReadableOutput();
  }

}
