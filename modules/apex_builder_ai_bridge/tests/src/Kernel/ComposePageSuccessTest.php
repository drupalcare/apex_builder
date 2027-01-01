<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\apex_builder_compose\Exception\PageRefusedException;
use Drupal\apex_builder_compose\Exception\TextFormatRefusedException;
use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\PageRefusal;
use Drupal\apex_builder_compose\Service\Compose\ComposeEngineInterface;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;
use Drupal\apex_builder_compose\Service\Generate\SpecGeneratorInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\apex_builder_ai_bridge\Stub\ComposeEngineStub;
use Drupal\Tests\apex_builder_ai_bridge\Stub\SpecGeneratorStub;
use Drupal\Tests\apex_builder_ai_bridge\Stub\SpecValidatorStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * What `apex_compose_page` does once a plan actually comes back.
 *
 * The only tool in either bridge that creates content; without a provider it
 * returns early, so this runs the branch past that check. Three rules hold:
 *
 * 1. it creates a new page, never edits an existing one;
 * 2. the page is unpublished; and
 * 3. it never appends.
 *
 * All three are decided in this module before the compose engine is called,
 * so they are asserted against the arguments the engine received.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class ComposePageSuccessTest extends KernelTestBase {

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
    'file',
    'image',
    'key',
    'ai',
    'apex',
    'apex_ai_gateway',
    'apex_builder',
    'apex_builder_ai',
    'apex_builder_compose',
    'apex_builder_ai_bridge',
  ];

  /**
   * The bundle the tool is hardwired to create.
   */
  private const BUNDLE = 'apex_landing_page';

  /**
   * The stubbed plan generator.
   */
  private SpecGeneratorStub $generator;

  /**
   * The stubbed compose engine, which records what it was asked to do.
   */
  private ComposeEngineStub $engine;

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * Whether the current test wants the real validator.
   *
   * Set before parent::setUp() so ::register can read it.
   */
  private bool $useRealValidator = FALSE;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);

    $container->register('apex_builder_compose.spec_generator', SpecGeneratorStub::class);
    $container->setAlias(SpecGeneratorInterface::class, 'apex_builder_compose.spec_generator');

    $container->register('apex_builder_compose.compose_engine', ComposeEngineStub::class);
    $container->setAlias(ComposeEngineInterface::class, 'apex_builder_compose.compose_engine');

    if (!$this->useRealValidator) {
      $container->register('apex_builder_compose.spec_validator', SpecValidatorStub::class);
      $container->setAlias(SpecValidatorInterface::class, 'apex_builder_compose.spec_validator');
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);

    // The tool asks the access handler about its hardwired bundle, so it has
    // to exist; the engine is stubbed, so its sections field is not needed.
    NodeType::create(['type' => self::BUNDLE, 'name' => 'Landing page'])->save();

    $this->generator = $this->container->get('apex_builder_compose.spec_generator');
    $this->engine = $this->container->get('apex_builder_compose.compose_engine');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    // 'access content' is required: node's create access is forbidden without
    // it ("The 'access content' permission is required.").
    $this->setUpCurrentUser(permissions: [
      'access content',
      'use apex builder ai compose',
      'create ' . self::BUNDLE . ' content',
    ]);
  }

  /**
   * Control: the stubs are wired in and the generator reports available.
   */
  public function testTheStubsAreWiredIn(): void {
    self::assertInstanceOf(
      SpecGeneratorStub::class,
      $this->container->get(SpecGeneratorInterface::class),
    );
    self::assertInstanceOf(
      ComposeEngineStub::class,
      $this->container->get(ComposeEngineInterface::class),
    );
    self::assertTrue($this->container->get(SpecGeneratorInterface::class)->isAvailable());
  }

  /**
   * A composed page is new, unpublished, owned by the caller, and not appended.
   *
   * The three rules, measured on the arguments the engine actually received.
   */
  public function testComposedPageIsAnUnpublishedNewDraft(): void {
    $this->validatorReturns(2);

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page about our cheese aging rooms',
      'title' => 'Aging Rooms',
    ]);

    $node = $this->engine->received;
    self::assertNotNull($node, 'The engine was called.');

    // Rule 2.
    self::assertFalse($node->isPublished(), 'The draft must be unpublished.');
    self::assertSame(self::BUNDLE, $node->bundle());
    self::assertSame('Aging Rooms', $node->label());
    self::assertSame(
      $this->container->get('current_user')->id(),
      $node->getOwnerId(),
      'The draft belongs to the person who asked for it.',
    );

    // Rule 3: FALSE, not merely falsy.
    self::assertFalse($this->engine->append, 'compose() must be told not to append.');

    // Rule 1: exactly one node exists.
    $all = $this->container->get('entity_type.manager')->getStorage('node')->loadMultiple();
    self::assertCount(1, $all);

    self::assertStringContainsString('UNPUBLISHED', $output);
    self::assertStringContainsString('2 section(s)', $output);
    // This account may create pages, not edit or delete them.
    self::assertStringNotContainsString('/node/' . $node->id() . '/edit', $output);
    self::assertStringContainsString('You may not edit it', $output);
    self::assertStringContainsString('ask someone who may delete that draft', $output);

    $this->setUpCurrentUser(permissions: [
      'access content',
      'use apex builder ai compose',
      'create ' . self::BUNDLE . ' content',
      'edit own ' . self::BUNDLE . ' content',
      'delete own ' . self::BUNDLE . ' content',
    ]);
    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A second page',
      'title' => 'Second',
    ]);
    self::assertStringContainsString('/node/' . $this->engine->received->id() . '/edit', $output);
    self::assertStringContainsString('delete that draft.', $output);
    self::assertStringNotContainsString('ask someone', $output);
  }

  /**
   * The brief reaches the generator, and its raw plan reaches the validator.
   *
   * The generator's return is still untrusted, so the validator hand-off is a
   * safety step.
   */
  public function testTheBriefIsSentAndTheRawPlanIsValidated(): void {
    $this->validatorReturns(1);
    $this->generator->plan = ['sections' => [['type' => 'anything']]];

    $this->runTool('apex_content:compose_page', [
      'brief' => 'Cheese aging',
      'title' => 'Aging',
    ]);

    self::assertSame(['Cheese aging'], $this->generator->briefs);
    self::assertSame(
      $this->generator->plan,
      $this->container->get('apex_builder_compose.spec_validator')->received,
      'The raw plan went to the validator, not straight to the engine.',
    );
  }

  /**
   * A plan the site cannot build creates nothing, and says why.
   *
   * The real validator runs here: with no section modules its registry is
   * empty, so an invented section type is dropped and the tool must refuse
   * rather than create an empty page.
   */
  public function testPlanWithNoBuildableSectionsCreatesNothing(): void {
    $this->useRealValidator = TRUE;
    $this->restartContainerWithRealValidator();

    $this->generator->plan = [
      'sections' => [['type' => 'a_section_type_this_site_does_not_have']],
    ];

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'Something impossible',
      'title' => 'Impossible',
    ]);

    self::assertStringContainsString('no sections this site can actually build', $output);
    self::assertStringContainsString('apex_list_composable_sections', $output);
    self::assertNull($this->engine->received, 'The engine was never called.');
    self::assertSame(
      [],
      $this->container->get('entity_type.manager')->getStorage('node')->loadMultiple(),
      'No node may be left behind.',
    );
  }

  /**
   * A generator failure creates nothing and is answered in words.
   */
  public function testGeneratorFailureCreatesNothing(): void {
    $this->generator->failWith = new \RuntimeException('The model returned prose.');

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page',
      'title' => 'A page',
    ]);

    self::assertStringContainsString('could not be generated', $output);
    // The raw detail goes to the log, never back to the model.
    self::assertStringNotContainsString('The model returned prose.', $output);
    self::assertStringNotContainsString('#0 ', $output, 'No stack trace.');
    self::assertSame(
      [],
      $this->container->get('entity_type.manager')->getStorage('node')->loadMultiple(),
    );
  }

  /**
   * An engine failure is reported, not swallowed, and its detail is not leaked.
   *
   * The engine throws when the bundle has no sections field (the site lacks
   * apex_builder_landing_page); a storage error carries SQL. Neither belongs
   * in what the model is told.
   */
  public function testAnEngineFailureIsReported(): void {
    $this->validatorReturns(1);
    $this->engine->failWith = new \LogicException('SQLSTATE[42S02]: secret_table missing');

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page',
      'title' => 'A page',
    ]);

    self::assertStringContainsString('could not be composed', $output);
    self::assertStringNotContainsString('SQLSTATE', $output);
    self::assertStringNotContainsString('secret_table', $output);
  }

  /**
   * A text-format refusal is answered as a permission gap, naming the field.
   */
  public function testTextFormatRefusalIsPermissionGap(): void {
    $this->validatorReturns(1);
    $this->engine->failWith = new TextFormatRefusedException('hero', 'h_body');

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page',
      'title' => 'A page',
    ]);

    self::assertStringContainsString('was not built', $output);
    self::assertStringContainsString('"h_body" field of the "hero" section', $output);
    self::assertStringContainsString('Ask a site administrator', $output);
    // Control: the generic failure wording is not used for this case.
    self::assertStringNotContainsString('could not be composed', $output);
  }

  /**
   * An account that may not make a draft is told so.
   */
  public function testDraftRefusalIsPermissionGap(): void {
    $this->validatorReturns(1);
    $this->engine->failWith = new PageRefusedException(PageRefusal::NoDraft);

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page',
      'title' => 'A page',
    ]);

    self::assertStringContainsString('may not save it as a draft', $output);
    self::assertStringNotContainsString('UNPUBLISHED', $output);
  }

  /**
   * A list that could not be made is named in the answer.
   */
  public function testMissingListIsNamed(): void {
    $this->validatorReturns(1);
    $context = ['brief' => 'A page', 'title' => 'A page'];
    self::assertStringNotContainsString('could not be made', $this->runTool('apex_content:compose_page', $context));

    $this->engine->missing = ['event Accordion (apex_compose_event_vvja_6)'];
    $output = $this->runTool('apex_content:compose_page', $context);

    self::assertStringContainsString('could not be made', $output);
    self::assertStringContainsString('event Accordion (apex_compose_event_vvja_6)', $output);
  }

  /**
   * With no usable text format, the AI is never called.
   *
   * The control is every other test here, where the preflight answers TRUE
   * and the generator does receive the brief.
   */
  public function testNoUsableTextFormatSpendsNoAiCredit(): void {
    $this->engine->textFormatAvailable = FALSE;

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page',
      'title' => 'A page',
    ]);

    self::assertStringContainsString('filtered text format', $output);
    self::assertSame([], $this->generator->briefs, 'The generator was never called.');
    self::assertNull($this->engine->spec, 'Compose was never attempted.');
  }

  /**
   * A brief and a title are both required, and neither may be omitted.
   *
   * Both spellings: supplied-but-empty, and not supplied at all (see
   * SafeContextTrait).
   */
  public function testBriefAndTitleAreBothRequired(): void {
    $output = $this->runTool('apex_content:compose_page', ['brief' => 'A page']);
    self::assertStringContainsString('required', $output);

    $tool = $this->tools->createInstance('apex_content:compose_page');
    $tool->execute();
    self::assertStringContainsString('required', $tool->getReadableOutput());

    self::assertSame([], $this->generator->briefs, 'The generator was never called.');
    self::assertSame(
      [],
      $this->container->get('entity_type.manager')->getStorage('node')->loadMultiple(),
    );
  }

  /**
   * Without the permission nothing is generated and nothing is created.
   */
  public function testThePermissionIsRequired(): void {
    $this->setUpCurrentUser(permissions: []);

    $output = $this->runTool('apex_content:compose_page', [
      'brief' => 'A page',
      'title' => 'A page',
    ]);

    self::assertStringContainsString('use apex builder ai compose', $output);
    self::assertSame([], $this->generator->briefs);
  }

  /**
   * Points the stub validator at a spec with the given number of sections.
   *
   * @param int $count
   *   How many sections survive validation.
   */
  private function validatorReturns(int $count): void {
    $sections = [];

    for ($i = 0; $i < $count; $i++) {
      $sections[] = ['type' => 'section_' . $i];
    }

    $this->container->get('apex_builder_compose.spec_validator')->spec = new PageSpec($sections);
  }

  /**
   * Rebuilds the container so the real validator is in place.
   *
   * ::register runs during parent::setUp(), before a test can set the flag.
   * The stubs are re-taken because the setUp ones belong to the discarded
   * container.
   */
  private function restartContainerWithRealValidator(): void {
    $this->container->get('kernel')->rebuildContainer();
    $this->generator = $this->container->get('apex_builder_compose.spec_generator');
    $this->engine = $this->container->get('apex_builder_compose.compose_engine');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');
  }

  /**
   * Runs a tool and returns what it would say.
   *
   * @param string $id
   *   The plugin id.
   * @param array<string, mixed> $context
   *   Context values.
   *
   * @return string
   *   The readable output.
   */
  private function runTool(string $id, array $context = []): string {
    $tool = $this->tools->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return $tool->getReadableOutput();
  }

}
