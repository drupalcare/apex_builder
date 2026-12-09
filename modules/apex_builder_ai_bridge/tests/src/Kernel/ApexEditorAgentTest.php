<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\Tests\apex_builder_ai_bridge\Traits\OptionalAiContribTrait;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The shipped agent installs itself and offers every content tool.
 *
 * Tools registered with drupal/ai but attached to no agent are reachable by
 * nobody; the roster assertion below keeps a tool from being added and then
 * left off the agent.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class ApexEditorAgentTest extends KernelTestBase {

  use OptionalAiContribTrait;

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
    'file',
    'image',
    'key',
    'ai',
    'ai_agents',
    'ai_assistant_api',
    'apex',
    'apex_ai_gateway',
    'apex_builder',
    'apex_builder_ai',
    'apex_builder_assist',
    // The paragraphs modules are apex_builder_compose's dependencies. Compose
    // must be here: ai_agents drops tools whose plugin does not exist, which
    // would fail the roster assertion for an unrelated reason.
    'paragraphs',
    'entity_reference_revisions',
    'apex_builder_compose',
    'apex_builder_ai_bridge',
  ];

  /**
   * Every tool the agent must offer.
   *
   * Listed explicitly, not read from the config under test, which would pass
   * when a tool is deleted from both at once.
   *
   * @var list<string>
   */
  private const EXPECTED_TOOLS = [
    'apex_content:describe_content_model',
    'apex_content:describe_assist_profile',
    'apex_content:describe_bundle_schema',
    'apex_content:list_composable_sections',
    'apex_content:check_compose_availability',
    'apex_content:assist_field',
    'apex_content:compose_page',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->skipWithoutOptionalContrib(['ai_agents', 'ai_assistant_api']);
    parent::setUp();
    $this->installConfig(['apex_builder_ai_bridge']);
  }

  /**
   * The agent installs from config/optional and carries the right tools.
   */
  public function testTheAgentInstallsWithEveryContentTool(): void {
    $agent = $this->container->get('entity_type.manager')
      ->getStorage('ai_agent')
      ->load('apex_editor');

    self::assertNotNull($agent, 'The agent installed from config/optional.');

    $tools = $agent->get('tools');
    self::assertIsArray($tools);

    foreach (self::EXPECTED_TOOLS as $id) {
      self::assertArrayHasKey($id, $tools, $id . ' is not offered by the agent.');
      self::assertTrue((bool) $tools[$id], $id . ' is listed but switched off.');
    }

    // The reverse: nothing is offered that does not exist.
    $definitions = $this->container->get('plugin.manager.ai.function_calls')->getDefinitions();

    foreach (array_keys($tools) as $id) {
      self::assertArrayHasKey(
        $id,
        $definitions,
        sprintf('The agent offers "%s", which no plugin provides.', (string) $id),
      );
    }
  }

  /**
   * The assistant installs, points at the agent, and uses the site's provider.
   */
  public function testTheAssistantInstallsAndPointsAtTheAgent(): void {
    $assistant = $this->container->get('entity_type.manager')
      ->getStorage('ai_assistant')
      ->load('apex_editor');

    self::assertNotNull($assistant, 'The assistant installed from config/optional.');
    self::assertSame('apex_editor', $assistant->get('ai_agent'));

    // `__default__` resolves the site's own chat provider; a concrete id here
    // would bake a vendor into shipped config.
    self::assertSame('__default__', $assistant->get('llm_provider'));
    self::assertTrue((bool) $assistant->get('use_function_calling'));
  }

  /**
   * Uninstalling this module removes both entities.
   *
   * Both YAML files declare `dependencies.enforced.module`, but `ai_agent`
   * recalculates its dependencies on install and folds enforced ownership into
   * the plain module list (no `enforced` key is stored). What decides whether
   * uninstall cleans up is this module appearing in the module dependencies,
   * so that is asserted; the declaration stays because a future ai_agents
   * release may stop flattening it.
   */
  public function testUninstallingThisModuleWouldRemoveBothEntities(): void {
    $storage = $this->container->get('entity_type.manager');

    foreach ([['ai_agent', 'apex_editor'], ['ai_assistant', 'apex_editor']] as [$type, $id]) {
      $entity = $storage->getStorage($type)->load($id);
      self::assertNotNull($entity);

      $dependencies = $entity->getDependencies();
      $modules = array_merge(
        $dependencies['module'] ?? [],
        $dependencies['enforced']['module'] ?? [],
      );

      self::assertContains(
        'apex_builder_ai_bridge',
        $modules,
        sprintf(
          '%s would survive uninstall as an orphan. Actual: %s',
          $type,
          (string) json_encode($dependencies),
        ),
      );
    }
  }

  /**
   * The shipped YAML states enforced ownership, whatever the entity does then.
   *
   * Read from the file, since the recalculation above hides it from storage.
   */
  public function testTheShippedFilesDeclareEnforcedOwnership(): void {
    $dir = dirname(__DIR__, 3) . '/config/optional';

    foreach ([
      'ai_agents.ai_agent.apex_editor.yml',
      'ai_assistant_api.ai_assistant.apex_editor.yml',
    ] as $file) {
      $path = $dir . '/' . $file;
      self::assertFileExists($path);

      $text = (string) file_get_contents($path);
      self::assertStringContainsString(
        'enforced:',
        $text,
        $file . ' must declare dependencies.enforced.module.',
      );
      self::assertStringContainsString('apex_builder_ai_bridge', $text);
    }
  }

}
