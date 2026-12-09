<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Kernel;

use Drupal\Tests\apex_builder_ai_bridge\Traits\OptionalAiContribTrait;

use Drupal\apex_builder_ai_bridge\Service\Chat\EditorSurfaceInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The editor chat appears on exactly the forms that should have it.
 *
 * Four gates, asserted separately: the widget reaches an agent that drafts
 * text and composes pages, and a combined test cannot say which gate failed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_builder_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class EditorSurfaceTest extends KernelTestBase {

  use OptionalAiContribTrait;

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * `ai_chatbot` is enabled per test; the first test needs a site without it.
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
    'apex_builder_ai_bridge',
  ];

  /**
   * A bundle apex_builder_assist has a drafting profile for.
   */
  private const DRAFTABLE_BUNDLE = 'apex_faq';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->skipWithoutOptionalContrib(['ai_agents', 'ai_assistant_api']);
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->setUpCurrentUser(permissions: ['use apex builder ai assist']);
  }

  /**
   * Without ai_chatbot there is no surface, and no error either.
   */
  public function testWithoutTheChatbotModuleThereIsNoSurface(): void {
    self::assertFalse($this->surface()->isAvailable(self::DRAFTABLE_BUNDLE));
    self::assertSame([], $this->surface()->build(self::DRAFTABLE_BUNDLE));
  }

  /**
   * With everything in place it is available and renders.
   */
  public function testWithEverythingInPlaceItRenders(): void {
    $this->enableChatbot();

    self::assertTrue(
      $this->surface()->isAvailable(self::DRAFTABLE_BUNDLE),
      'All four gates pass: module, drafting profile, permission, assistant.',
    );
    self::assertNotSame([], $this->surface()->build(self::DRAFTABLE_BUNDLE));
  }

  /**
   * The widget carries the assistant's name, not the plugin's default.
   *
   * `#header` is `configuration['label']`; unset, the bar that opens the chat
   * has no name and `bot_name` falls back to "Generic Chatbot".
   */
  public function testTheWidgetCarriesTheAssistantsIdentity(): void {
    $this->enableChatbot();

    $build = $this->surface()->build(self::DRAFTABLE_BUNDLE);

    self::assertNotSame([], $build, 'Precondition: it renders at all.');
    self::assertSame(
      'APEX Editor',
      (string) ($build['#header'] ?? ''),
      'The bar that opens the chat is named after the assistant.',
    );
  }

  /**
   * A content type APEX Builder cannot draft for gets no chat.
   *
   * The bundle gate is delegated to apex_builder_assist; a bundle with no
   * profile is one this chat has nothing to say about.
   */
  public function testBundleWithoutDraftingProfileGetsNoSurface(): void {
    $this->enableChatbot();

    self::assertFalse($this->surface()->isAvailable('not_an_apex_bundle'));
    self::assertSame([], $this->surface()->build('not_an_apex_bundle'));
  }

  /**
   * Landing pages get no chat, because they are composed rather than written.
   *
   * Eleven content types have fields to fill; the landing page has sections.
   */
  public function testTheLandingPageGetsNoSurface(): void {
    $this->enableChatbot();

    self::assertFalse($this->surface()->isAvailable('apex_landing_page'));
  }

  /**
   * Without the permission there is no surface.
   */
  public function testWithoutThePermissionThereIsNoSurface(): void {
    $this->enableChatbot();
    $this->setUpCurrentUser(permissions: []);

    self::assertFalse($this->surface()->isAvailable(self::DRAFTABLE_BUNDLE));
    self::assertSame([], $this->surface()->build(self::DRAFTABLE_BUNDLE));
  }

  /**
   * With the assistant deleted there is no surface.
   */
  public function testWithoutTheAssistantThereIsNoSurface(): void {
    $this->enableChatbot();
    self::assertTrue($this->surface()->isAvailable(self::DRAFTABLE_BUNDLE), 'Precondition.');

    $storage = $this->container->get('entity_type.manager')->getStorage('ai_assistant');
    $assistant = $storage->load('apex_editor');
    self::assertNotNull($assistant, 'Precondition: the shipped assistant exists.');
    $assistant->delete();

    self::assertFalse($this->surface()->isAvailable(self::DRAFTABLE_BUNDLE));
  }

  /**
   * Enables ai_chatbot and installs this module's shipped assistant.
   */
  private function enableChatbot(): void {
    $this->enableModules(['ai_chatbot']);
    $this->installConfig(['apex_builder_ai_bridge']);
  }

  /**
   * The service, freshly resolved.
   *
   * Fetched per call: a reference taken before enableModules() would answer
   * with the old module list.
   *
   * @return \Drupal\apex_builder_ai_bridge\Service\Chat\EditorSurfaceInterface
   *   The editor surface.
   */
  private function surface(): EditorSurfaceInterface {
    return $this->container->get(EditorSurfaceInterface::class);
  }

}
