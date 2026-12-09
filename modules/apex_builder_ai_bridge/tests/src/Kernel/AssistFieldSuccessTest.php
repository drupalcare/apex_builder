<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_assist\Service\Assist\AssistServiceInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_builder_ai_bridge\Stub\AssistServiceStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * What `apex_assist_field` does once the gateway actually answers.
 *
 * The companion to GenerateSchemeSuccessTest in apex_ai_bridge: without a
 * provider the tool returns early, so this runs the branch past that check.
 * The tool infers the operation from existing text (empty means Draft,
 * non-empty Improve) and turns every thrown failure into a sentence.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class AssistFieldSuccessTest extends KernelTestBase {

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
    // apex_builder_assist's PlaceholderImageProvider takes file.repository; a
    // missing service fails the container compile.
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
   * The stubbed assist service.
   */
  private AssistServiceStub $assist;

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);

    $container->register('apex_builder_assist.assist_service', AssistServiceStub::class);
    $container->setAlias(AssistServiceInterface::class, 'apex_builder_assist.assist_service');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // After parent::setUp(): enableModules() rebuilds the container.
    $this->assist = $this->container->get('apex_builder_assist.assist_service');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    $this->setUpCurrentUser(permissions: ['use apex builder ai assist']);
  }

  /**
   * Control: the stub is the service the tool will call, and it is available.
   */
  public function testTheStubIsWiredIn(): void {
    self::assertInstanceOf(
      AssistServiceStub::class,
      $this->container->get(AssistServiceInterface::class),
    );
    self::assertTrue($this->container->get(AssistServiceInterface::class)->isAvailable());
  }

  /**
   * With no existing text the tool asks for a Draft, and returns it unsaved.
   */
  public function testAnEmptyFieldIsDrafted(): void {
    $this->assist->text = 'Cheddar ages for at least nine months.';

    $output = $this->runTool('apex_content:assist_field', [
      'bundle' => 'apex_faq',
      'field' => 'apex_faq_answer',
      'title' => 'How long is cheddar aged?',
    ]);

    self::assertCount(1, $this->assist->requests);
    self::assertSame(AssistOperation::Draft, $this->assist->requests[0]->operation);

    self::assertStringContainsString('Cheddar ages for at least nine months.', $output);
    self::assertStringContainsString('Draft', $output);

    // The tool returns text; it never writes it.
    self::assertStringContainsString('NOT been saved', $output);
  }

  /**
   * With existing text the tool asks for an Improve instead.
   */
  public function testAnExistingValueIsImproved(): void {
    $output = $this->runTool('apex_content:assist_field', [
      'bundle' => 'apex_faq',
      'field' => 'apex_faq_answer',
      'current_value' => 'its aged a while',
    ]);

    self::assertSame(AssistOperation::Improve, $this->assist->requests[0]->operation);
    self::assertSame('its aged a while', $this->assist->requests[0]->currentValue);
    self::assertStringContainsString('Improved text', $output);
  }

  /**
   * The editor's hint and tone reach the service unchanged.
   */
  public function testTheHintAndToneArePassedThrough(): void {
    $this->runTool('apex_content:assist_field', [
      'bundle' => 'apex_faq',
      'field' => 'apex_faq_question',
      'title' => 'Aging',
      'hint' => 'mention the rind',
      'tone' => 'plain',
    ]);

    $request = $this->assist->requests[0];

    self::assertSame('apex_faq', $request->bundle);
    self::assertSame('apex_faq_question', $request->field);
    self::assertSame('Aging', $request->title);
    self::assertSame('mention the rind', $request->hint);
    self::assertSame('plain', $request->tone);
  }

  /**
   * A thrown failure becomes a sentence, not a stack trace.
   */
  public function testThrownFailureIsAnsweredInWords(): void {
    $this->assist->failWith = new \RuntimeException('That field is not assistable.');

    $output = $this->runTool('apex_content:assist_field', [
      'bundle' => 'apex_faq',
      'field' => 'apex_faq_answer',
    ]);

    self::assertStringContainsString('could not be drafted', $output);
    self::assertStringContainsString('That field is not assistable.', $output);
    self::assertStringNotContainsString('#0 ', $output, 'No stack trace.');
  }

  /**
   * Without the permission the tool refuses, whatever the gateway says.
   *
   * The stub reports available, so a refusal here can only come from the
   * permission check.
   */
  public function testThePermissionIsRequired(): void {
    $this->setUpCurrentUser(permissions: []);

    $output = $this->runTool('apex_content:assist_field', [
      'bundle' => 'apex_faq',
      'field' => 'apex_faq_answer',
    ]);

    self::assertStringContainsString('use apex builder ai assist', $output);
    self::assertSame([], $this->assist->requests, 'The service was never called.');
  }

  /**
   * A missing bundle or field is answered rather than sent on.
   *
   * `Context::getContextValue()` throws for a required context with no value,
   * and `FunctionCallBase::populateValues()` sets only the arguments the model
   * returned; `SafeContextTrait` makes the omission reach the tool's own
   * sentence, and this assertion keeps it.
   */
  public function testBundleAndFieldAreBothRequired(): void {
    $output = $this->runTool('apex_content:assist_field', ['bundle' => 'apex_faq']);

    self::assertStringContainsString('required', $output);
    self::assertSame([], $this->assist->requests);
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
