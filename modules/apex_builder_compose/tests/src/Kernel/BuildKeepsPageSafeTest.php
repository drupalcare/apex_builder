<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Kernel;

use Drupal\apex_builder_compose\Hook\ApexBuilderComposeHooks;
use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;
use Drupal\content_translation\Controller\ContentTranslationController;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Field\Entity\BaseFieldOverride;
use Drupal\Core\Form\FormAjaxException;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * The Build button never publishes a draft and never loses a finished page.
 *
 * The composed page holds AI copy, placeholder images and links that go
 * nowhere, so a new page has to stay unpublished until an editor publishes it,
 * and rebuilding a page has to leave the earlier version as a revision.
 *
 * Goes through the real node form with the real panel: the form is submitted
 * by the Build button, as an Ajax request does, and then its callback runs.
 * buildAfterOtherClicks() posts each click, so core caches the form between
 * them as it does on a site.
 */
#[Group('apex_builder_compose')]
#[RunTestsInSeparateProcesses]
final class BuildKeepsPageSafeTest extends KernelTestBase {

  use ContentModerationTestTrait;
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
    'link',
    'filter',
    'file',
    'node',
    'paragraphs',
    'entity_reference_revisions',
    'apex_ai_gateway',
    'apex_builder_ai',
    // Swaps the AI gateway for a stub that is always available.
    'apex_builder_ai_test',
    'apex_builder_compose',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node']);

    ParagraphsType::create(['id' => 'hero_bundle', 'label' => 'Hero'])->save();
    FieldStorageConfig::create([
      'entity_type' => 'paragraph',
      'field_name' => 'pb_content_title',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'entity_type' => 'paragraph',
      'field_name' => 'pb_content_title',
      'bundle' => 'hero_bundle',
      'label' => 'Title',
    ])->save();

    // As apex_builder_landing_page ships it: new revisions by default.
    NodeType::create([
      'type' => 'landing',
      'name' => 'Landing',
      'new_revision' => TRUE,
    ])->save();
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => 'apex_sections',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'paragraph'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'entity_type' => 'node',
      'field_name' => 'apex_sections',
      'bundle' => 'landing',
    ])->save();

    // Burn uid 1, which bypasses every permission check.
    $this->createUser();
    $this->setCurrentUser($this->createUser([
      'access content',
      'create landing content',
      'edit any landing content',
      'use apex builder ai compose',
    ]));
  }

  /**
   * Presses "Build page" on the node's form and returns the saved page.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node the form edits.
   * @param bool $pending
   *   TRUE when the build is expected to save a pending draft revision.
   *
   * @return \Drupal\node\NodeInterface
   *   The page, loaded again from storage; its latest revision when pending.
   */
  private function pressBuild(NodeInterface $node, bool $pending = FALSE): NodeInterface {
    $commands = $this->submitBuild($node);
    $this->assertSame('redirect', $commands[0]['command'] ?? NULL, 'Control: the page was built.');

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();
    $pages = $pending
      ? [$storage->loadRevision($storage->getLatestRevisionId($node->id()))]
      : $storage->loadByProperties(['title' => 'Built page']);
    $this->assertCount(1, $pages, 'Control: one page was saved.');
    $page = reset($pages);
    $this->assertInstanceOf(NodeInterface::class, $page);
    $this->assertSame('Built headline', $this->headline($page), 'Control: the page holds the composed section.');

    return $page;
  }

  /**
   * Presses a build button on the node's form.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node the form edits.
   * @param array<string, mixed> $storage
   *   Form state storage, as a translation form sets it.
   * @param string $button
   *   The name of the button.
   * @param string|null $openedChanged
   *   The time in the form's hidden field; by default the node's own, as when
   *   nobody saved in between.
   *
   * @return list<array<string, mixed>>
   *   The Ajax commands of the answer.
   */
  private function submitBuild(NodeInterface $node, array $storage = [], string $button = 'apex_compose_build', ?string $openedChanged = NULL): array {
    $langcode = $storage['langcode'] ?? $node->language()->getId();
    $opened = $node->hasTranslation($langcode) ? $node->getTranslation($langcode) : $node;
    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('node', 'default')
      ->setEntity($node);
    $formState = (new FormState())->setStorage($storage)->setValues([
      // submitForm() copies the values to the user input.
      'title' => [['value' => 'Built page']],
      'changed' => $openedChanged ?? (string) $opened->getChangedTime(),
      'apex_compose_spec' => json_encode([
        'sections' => [
          [
            'bundle' => 'hero_bundle',
            'fields' => ['pb_content_title' => 'Built headline'],
          ],
        ],
      ]),
      '_triggering_element_name' => $button,
    ]);
    $this->container->get('form_builder')->submitForm($formObject, $formState);
    $this->assertSame(
      $button,
      $formState->getTriggeringElement()['#name'] ?? NULL,
      'Control: the real Build button was pressed.',
    );
    $form = $formState->getCompleteForm();

    return ApexBuilderComposeHooks::buildAjax($form, $formState)->getCommands();
  }

  /**
   * Presses "Add Hero", "Generate page" and "Build page", one post each.
   *
   * The first click rebuilds the form, and from then on core caches it with
   * its node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node the form edits.
   * @param array<string, mixed> $storage
   *   Form state storage, as a translation form sets it.
   * @param bool $bare
   *   TRUE to take the submit handler off Generate. It then stands for any
   *   button, of any module, that runs the form's own submit handler.
   *
   * @return list<array<string, mixed>>
   *   The Ajax commands of the Build answer.
   */
  private function buildAfterOtherClicks(NodeInterface $node, array $storage, bool $bare): array {
    EntityFormDisplay::load('node.landing.default')?->delete();
    EntityFormDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'landing',
      'mode' => 'default',
      'status' => TRUE,
    ])->setComponent('apex_sections', [
      'type' => 'paragraphs',
      'settings' => ['add_mode' => 'button'],
    ])->save();

    [$form] = $this->click($node, $storage);
    $input = [
      'form_id' => $form['#form_id'],
      'form_token' => $this->container->get('csrf_token')->get($form['#token']),
      'title' => [['value' => 'Built page']],
      'changed' => (string) $form['changed']['#value'],
      'apex_compose_spec' => json_encode([
        'sections' => [
          [
            'bundle' => 'hero_bundle',
            'fields' => ['pb_content_title' => 'Built headline'],
          ],
        ],
      ]),
    ];

    // Paragraphs hides the button while translating. A post without a button,
    // as an Ajax select sends it, rebuilds and caches the form as well.
    $add = $form['apex_sections']['widget']['add_more']['add_more_button_hero_bundle']['#value'] ?? NULL;
    $this->assertSame($node->isDefaultTranslation() && ($storage['langcode'] ?? 'en') === 'en', $add !== NULL);
    [$form] = $this->click($node, $storage, $input + [
      'form_build_id' => $form['#build_id'],
    ] + ($add === NULL ? [] : ['apex_sections_hero_bundle_add_more' => (string) $add]));
    $cache = $this->container->get('keyvalue.expirable')->get('form');
    $cached = $cache->get($form['#build_id']);
    $this->assertIsArray($cached, 'Control: the form is cached.');
    if ($bare) {
      $cached['apex_compose']['generate']['#submit'] = [];
      $cache->setWithExpire($form['#build_id'], $cached, 3600);
    }

    [$form, $formState] = $this->click($node, $storage, $input + [
      'form_build_id' => $form['#build_id'],
      'op' => (string) $form['apex_compose']['generate']['#value'],
    ]);
    $this->assertTrue($formState->isExecuted(), 'Control: Generate was pressed.');
    $this->assertSame([], $formState->getErrors());
    $formNode = $formState->getFormObject()->getEntity();
    $this->assertSame($bare, (int) $formNode->getOwnerId() === 0, 'Only a button without a handler of its own spoils the node of the form.');

    [$form, $formState] = $this->click($node, $storage, $input + [
      'form_build_id' => $form['#build_id'],
      'apex_compose_build' => (string) $form['apex_compose']['actions']['build']['#value'],
    ]);
    $this->assertSame('apex_compose_build', $formState->getTriggeringElement()['#name'] ?? NULL);

    return ApexBuilderComposeHooks::buildAjax($form, $formState)->getCommands();
  }

  /**
   * Opens the node form, or posts one Ajax click to it.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node the form edits.
   * @param array<string, mixed> $storage
   *   Form state storage, as a translation form sets it.
   * @param array<string, mixed> $input
   *   The posted values; empty to open the form.
   *
   * @return array{array<string, mixed>, \Drupal\Core\Form\FormStateInterface}
   *   The form and its state.
   */
  private function click(NodeInterface $node, array $storage, array $input = []): array {
    $stack = $this->container->get('request_stack');
    $request = $input === []
      ? Request::create('/')
      : Request::create('/?ajax_form=1', 'POST', $input);
    $request->setSession($stack->getSession());
    $request->attributes->add($stack->getCurrentRequest()->attributes->all());
    // Each request starts from its own copy, as a page request does.
    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('node', 'default')
      ->setEntity(clone $node);
    $formState = (new FormState())->setStorage($storage);
    $stack->push($request);
    try {
      $form = $this->container->get('form_builder')->buildForm($formObject, $formState);
      $this->assertSame([], $input, 'Control: a click is answered as Ajax.');
    }
    catch (FormAjaxException $e) {
      $form = $e->getForm();
      $formState = $e->getFormState();
    }
    finally {
      $stack->pop();
    }
    $this->assertInstanceOf(FormStateInterface::class, $formState);

    return [$form, $formState];
  }

  /**
   * Reads the headline of a page's first section.
   *
   * @param \Drupal\node\NodeInterface $page
   *   The page, in the language to read.
   *
   * @return string|null
   *   The headline.
   */
  private function headline(NodeInterface $page): ?string {
    return $page->get('apex_sections')->referencedEntities()[0]->get('pb_content_title')->value;
  }

  /**
   * Puts the landing type in a workflow that starts published.
   */
  private function moderateStartingPublished(): void {
    $this->enableModules(['workflows', 'content_moderation']);
    $this->installEntitySchema('content_moderation_state');
    $workflow = $this->createEditorialWorkflow();
    $configuration = $workflow->getTypePlugin()->getConfiguration();
    $configuration['default_moderation_state'] = 'published';
    $workflow->getTypePlugin()->setConfiguration($configuration);
    $this->addEntityTypeAndBundleToWorkflow($workflow, 'node', 'landing');
  }

  /**
   * Logs in an editor who may build pages.
   *
   * @param list<string> $extra
   *   Permissions on top of the ones Build needs.
   */
  private function logInEditor(array $extra = []): void {
    $this->setCurrentUser($this->createUser([
      'access content',
      'create landing content',
      'edit any landing content',
      'use apex builder ai compose',
      ...$extra,
    ]));
  }

  /**
   * Creates a published English page and starts its French translation.
   *
   * Goes through core's own controller, which copies the English values.
   *
   * @return \Drupal\node\NodeInterface
   *   The page as the "Add translation" form receives it.
   */
  private function startTranslation(): NodeInterface {
    $hero = Paragraph::create(['type' => 'hero_bundle', 'pb_content_title' => 'English']);
    $hero->save();
    $node = Node::create([
      'type' => 'landing',
      'title' => 'English page',
      'langcode' => 'en',
      'status' => 1,
      'uid' => $this->container->get('current_user')->id(),
      'apex_sections' => [$hero],
    ]);
    $node->save();
    $this->assertTrue($node->isPublished(), 'Control: the English page is live.');
    $node = Node::load($node->id());
    $languages = $this->container->get('language_manager')->getLanguages();
    ContentTranslationController::create($this->container)
      ->prepareTranslation($node, $languages['en'], $languages['fr']);
    $this->assertTrue($node->getTranslation('fr')->isPublished(), 'Control: core copies the published status.');

    return $node;
  }

  /**
   * Makes the landing type translatable into French.
   */
  private function enableTranslation(): void {
    $this->enableModules(['language', 'content_translation']);
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'landing', TRUE);
    // The translation form loads the anonymous account when no author is given.
    User::create(['uid' => 0, 'name' => '', 'status' => 0])->save();
  }

  /**
   * Counts a node's revisions.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   *
   * @return int
   *   The number of revisions in storage.
   */
  private function revisionCount(NodeInterface $node): int {
    return (int) $this->container->get('entity_type.manager')
      ->getStorage('node')
      ->getQuery()
      ->allRevisions()
      ->accessCheck(FALSE)
      ->condition('nid', $node->id())
      ->count()
      ->execute();
  }

  /**
   * Building a page on a new node leaves it unpublished.
   */
  public function testNewPageStaysUnpublished(): void {
    $page = $this->pressBuild(Node::create(['type' => 'landing']));

    $this->assertFalse($page->isPublished(), 'A newly built page is unpublished.');
    $messages = $this->container->get('messenger')->messagesByType('status');
    $this->assertCount(1, $messages);
    $this->assertStringContainsString('unpublished draft', (string) $messages[0], 'The editor is told the page is a draft.');
    // This editor lacks "administer node published status".
    $this->assertStringContainsString('who may publish', (string) $messages[0]);
    $this->assertStringNotContainsString('then publish it', (string) $messages[0]);

    $this->container->get('messenger')->deleteAll();
    $this->logInEditor(['administer node published status']);
    $this->submitBuild(Node::create(['type' => 'landing']));
    $messages = $this->container->get('messenger')->messagesByType('status');
    $this->assertCount(1, $messages);
    $this->assertStringContainsString('then publish it', (string) $messages[0]);

    // Creating pages does not include editing them.
    $this->container->get('messenger')->deleteAll();
    $this->setCurrentUser($this->createUser([
      'access content',
      'create landing content',
      'use apex builder ai compose',
    ]));
    $commands = $this->submitBuild(Node::create(['type' => 'landing']));
    $messages = $this->container->get('messenger')->messagesByType('status');
    $this->assertCount(1, $messages);
    $this->assertStringContainsString('You may not edit it', (string) $messages[0]);
    $this->assertStringNotContainsString('/edit', $commands[0]['url'], 'The editor is not sent to a form they may not open.');
  }

  /**
   * A new translation starts unpublished; the source page does not change.
   */
  public function testNewTranslationStartsUnpublished(): void {
    $this->enableTranslation();
    $node = $this->startTranslation();

    $commands = $this->submitBuild($node, ['langcode' => 'fr']);

    $this->assertSame('redirect', $commands[0]['command'] ?? NULL, print_r($commands, TRUE));
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
    $page = Node::load($node->id());
    $this->assertTrue($page->isPublished(), 'English is still live.');
    $this->assertSame('English page', $page->label());
    $this->assertSame('English', $this->headline($page));
    $french = $page->getTranslation('fr');
    $this->assertSame('Built headline', $this->headline($french), 'Control: French holds the composed section.');
    $this->assertFalse($french->isPublished(), 'The new translation is unpublished.');
    $this->assertSame((int) $this->container->get('current_user')->id(), (int) $french->getOwnerId());
    $this->assertSame(2, $this->revisionCount($page), 'The build made a revision.');
    $messages = $this->container->get('messenger')->messagesByType('status');
    $this->assertCount(1, $messages);
    $this->assertStringContainsString('translation was saved as an unpublished draft', (string) $messages[0]);

    // From here it is an existing page: its published state is the editor's.
    $french->setPublished()->save();
    foreach (['fr', 'en'] as $langcode) {
      $this->submitBuild(Node::load($node->id()), ['langcode' => $langcode]);
      $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
      $built = Node::load($node->id())->getTranslation($langcode);
      $this->assertSame('Built page', $built->label(), 'Control: this language was built.');
      $this->assertTrue($built->isPublished(), $langcode);
      $this->assertSame($page->getOwnerId(), $built->getOwnerId(), 'The page keeps its author.');
    }
  }

  /**
   * No click before Build changes the author or the status it saves.
   */
  public function testClicksBeforeBuildDoNotResetThePage(): void {
    $this->enableTranslation();
    $editor = (int) $this->container->get('current_user')->id();
    $author = (int) $this->createUser()->id();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');

    foreach ([FALSE, TRUE] as $bare) {
      $case = $bare ? 'a button without a handler' : 'Generate';
      $hero = Paragraph::create(['type' => 'hero_bundle', 'pb_content_title' => 'Old']);
      $hero->save();
      $node = Node::create([
        'type' => 'landing',
        'title' => 'Live page',
        'status' => 1,
        'uid' => $author,
        'created' => 1000000000,
        'langcode' => 'en',
        'apex_sections' => [$hero],
      ]);
      // Core touches the author and status only when there are translations.
      $node->addTranslation('fr', ['title' => 'French page', 'apex_sections' => [$hero]]);
      $node->save();
      $commands = $this->buildAfterOtherClicks(Node::load($node->id()), ['langcode' => 'en'], $bare);
      $this->assertSame('redirect', $commands[0]['command'] ?? NULL, $case . print_r($commands, TRUE));
      $storage->resetCache();
      $page = Node::load($node->id());
      $this->assertSame('Built headline', $this->headline($page), 'Control: the page was built.');
      $this->assertTrue($page->isPublished(), "The page stays online after $case.");
      $this->assertSame($author, (int) $page->getOwnerId(), "The page keeps its author after $case.");
      $this->assertSame(1000000000, (int) $page->getCreatedTime());

      // A new translation: French is a draft of the editor's, English stays.
      $node = $this->startTranslation();
      $commands = $this->buildAfterOtherClicks($node, ['langcode' => 'fr'], $bare);
      $this->assertSame('redirect', $commands[0]['command'] ?? NULL, $case . print_r($commands, TRUE));
      $storage->resetCache();
      $page = Node::load($node->id());
      $this->assertTrue($page->isPublished());
      $this->assertSame('English', $this->headline($page));
      $french = $page->getTranslation('fr');
      $this->assertSame('Built headline', $this->headline($french));
      $this->assertFalse($french->isPublished());
      $this->assertSame($editor, (int) $french->getOwnerId(), "The translation has an author after $case.");
      $this->assertSame('en', $french->get('content_translation_source')->value);
    }

    // With one status for all languages the form's node says "unpublished",
    // while the stored page is live.
    BaseFieldOverride::createFromBaseFieldDefinition(
      $this->container->get('entity_field.manager')->getBaseFieldDefinitions('node')['status'],
      'landing',
    )->setTranslatable(FALSE)->save();
    $node = $this->startTranslation();
    $commands = $this->buildAfterOtherClicks($node, ['langcode' => 'fr'], TRUE);
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertStringContainsString('share one published status', (string) $commands[0]['message']);
    $this->assertUnchangedEnglishPage($node);
  }

  /**
   * Build works on the pending draft the editor opened, not on the live page.
   */
  public function testClicksBeforeBuildKeepThePendingDraft(): void {
    $this->enableTranslation();
    $this->moderateStartingPublished();
    $this->logInEditor(['use editorial transition create_new_draft']);
    $author = (int) $this->createUser()->id();
    $hero = Paragraph::create(['type' => 'hero_bundle', 'pb_content_title' => 'Live']);
    $hero->save();
    $node = Node::create([
      'type' => 'landing',
      'title' => 'Live page',
      'uid' => $author,
      'langcode' => 'en',
      'moderation_state' => 'published',
      'apex_sections' => [$hero],
    ]);
    $node->addTranslation('fr', [
      'title' => 'Old French',
      'uid' => $author,
      'moderation_state' => 'published',
      'apex_sections' => [$hero],
    ]);
    $node->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $draft = $storage->createRevision(Node::load($node->id()), FALSE);
    $draft->setTitle('Draft title')->set('sticky', 1)->set('moderation_state', 'draft')->save();
    // French changes on the live page after the draft was made.
    $french = $storage->createRevision(Node::load($node->id())->getTranslation('fr'));
    $french->setTitle('New French')->set('moderation_state', 'published')->save();
    $storage->resetCache();
    $this->assertSame('New French', Node::load($node->id())->getTranslation('fr')->label());
    $draft = $storage->loadRevision($draft->getRevisionId());
    $this->assertFalse($draft->isDefaultRevision(), 'Control: the draft is pending.');
    $this->assertSame('Old French', $draft->getTranslation('fr')->label());

    $commands = $this->buildAfterOtherClicks($draft, ['langcode' => 'en'], TRUE);

    $this->assertSame('redirect', $commands[0]['command'] ?? NULL, print_r($commands, TRUE));
    $storage->resetCache();
    $latest = $storage->loadRevision($storage->getLatestRevisionId($node->id()));
    $this->assertSame('Built headline', $this->headline($latest));
    $this->assertSame('draft', $latest->get('moderation_state')->value);
    $this->assertSame($author, (int) $latest->getOwnerId());
    $this->assertTrue($latest->isSticky(), 'The other values of the draft are kept.');
    $this->assertSame('New French', $latest->getTranslation('fr')->label(), 'The draft does not bring back old text in another language.');
    $live = Node::load($node->id());
    $this->assertTrue($live->isPublished());
    $this->assertSame('Live page', $live->label());
    $this->assertSame('Live', $this->headline($live));
    $this->assertSame($author, (int) $live->getOwnerId());
  }

  /**
   * With shared sections, no language may replace them; adding is announced.
   */
  public function testSharedSectionsAreNeverReplaced(): void {
    $this->enableTranslation();
    $node = $this->startTranslation();
    $node->save();
    FieldConfig::loadByName('node', 'landing', 'apex_sections')->setTranslatable(FALSE)->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $messenger = $this->container->get('messenger');
    $load = function () use ($storage, $node): NodeInterface {
      $storage->resetCache();
      return Node::load($node->id());
    };
    $revisions = $this->revisionCount($node);

    $refused = [
      ['en', 'apex_compose_build'],
      ['fr', 'apex_compose_build'],
      ['fr', 'apex_compose_append'],
    ];
    foreach ($refused as [$langcode, $button]) {
      $commands = $this->submitBuild($load(), ['langcode' => $langcode], $button);
      $this->assertSame('message', $commands[0]['command'] ?? NULL, "$langcode $button");
      $this->assertStringContainsString('share one set of sections', (string) $commands[0]['message']);
      $this->assertStringNotContainsString('Build the page in its original language', (string) $commands[0]['message']);
      $this->assertSame($revisions, $this->revisionCount($node), 'Nothing was saved.');
      $this->assertSame('English', $this->headline($load()->getTranslation('fr')));
    }
    $this->assertCount(1, Paragraph::loadMultiple(), 'No section was left behind.');

    $commands = $this->submitBuild($load(), ['langcode' => 'en'], 'apex_compose_append');
    $this->assertSame('redirect', $commands[0]['command'] ?? NULL, print_r($commands, TRUE));
    foreach (['en', 'fr'] as $langcode) {
      $sections = $load()->getTranslation($langcode)->get('apex_sections')->referencedEntities();
      $this->assertCount(2, $sections, $langcode);
      $this->assertSame('English', $sections[0]->get('pb_content_title')->value);
    }
    $messages = $messenger->messagesByType('status');
    $this->assertCount(1, $messages);
    $this->assertStringContainsString('added to every language', (string) $messages[0]);

    // Control: a page with one language is built as before.
    $messenger->deleteAll();
    $single = Node::create(['type' => 'landing', 'title' => 'One language', 'langcode' => 'en']);
    $single->save();
    foreach (['apex_compose_build', 'apex_compose_append'] as $button) {
      $commands = $this->submitBuild(Node::load($single->id()), ['langcode' => 'en'], $button);
      $this->assertSame('redirect', $commands[0]['command'] ?? NULL, $button);
    }
    $this->assertSame([], $messenger->all());
  }

  /**
   * Under Content Moderation a new translation starts as a draft as well.
   */
  public function testNewModeratedTranslationStartsAsDraft(): void {
    $this->enableTranslation();
    $this->moderateStartingPublished();
    $this->logInEditor([
      'use editorial transition create_new_draft',
      'use editorial transition publish',
    ]);
    $node = $this->startTranslation();

    $commands = $this->submitBuild($node, ['langcode' => 'fr']);

    $this->assertSame('redirect', $commands[0]['command'] ?? NULL, print_r($commands, TRUE));
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();
    $live = Node::load($node->id());
    $this->assertTrue($live->isPublished());
    $this->assertSame('English', $this->headline($live));
    $this->assertFalse($live->hasTranslation('fr') && $live->getTranslation('fr')->isPublished(), 'French is not live.');
    $latest = $storage->loadRevision($storage->getLatestRevisionId($node->id()));
    $this->assertSame('draft', $latest->getTranslation('fr')->get('moderation_state')->value);
    $this->assertSame('Built headline', $this->headline($latest->getTranslation('fr')));
    $this->assertSame('published', $latest->getTranslation('en')->get('moderation_state')->value);
  }

  /**
   * A build that would change every language is refused and saves nothing.
   */
  public function testTranslationWithSharedFieldsIsRefused(): void {
    $this->enableTranslation();
    $field = FieldConfig::loadByName('node', 'landing', 'apex_sections');
    $field->setTranslatable(FALSE)->save();

    foreach (['apex_compose_build', 'apex_compose_append'] as $button) {
      $node = $this->startTranslation();
      $commands = $this->submitBuild($node, ['langcode' => 'fr'], $button);
      $this->assertSame('message', $commands[0]['command'] ?? NULL, $button);
      $this->assertStringContainsString('share one set of sections', (string) $commands[0]['message']);
      $this->assertUnchangedEnglishPage($node);
    }

    // The published status can be shared by the languages too. French could
    // then only be a draft by taking English offline.
    $field->setTranslatable(TRUE)->save();
    BaseFieldOverride::createFromBaseFieldDefinition(
      $this->container->get('entity_field.manager')->getBaseFieldDefinitions('node')['status'],
      'landing',
    )->setTranslatable(FALSE)->save();
    $node = $this->startTranslation();
    $commands = $this->submitBuild($node, ['langcode' => 'fr']);
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertStringContainsString('share one published status', (string) $commands[0]['message']);
    $this->assertUnchangedEnglishPage($node);
  }

  /**
   * Asserts a refused translation build left the stored page alone.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The page whose French build was refused.
   */
  private function assertUnchangedEnglishPage(NodeInterface $node): void {
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
    $page = Node::load($node->id());
    $this->assertTrue($page->isPublished());
    $this->assertFalse($page->hasTranslation('fr'));
    $this->assertSame('English', $this->headline($page));
    $this->assertSame(1, $this->revisionCount($page));
  }

  /**
   * An editor who may not make a draft gets a message, and nothing is saved.
   */
  public function testRefusedWhenEditorMayNotMakeDraft(): void {
    $this->moderateStartingPublished();
    // From "archived" this editor may only publish. With no transition at all
    // Content Moderation already denies access to the page.
    $this->logInEditor(['use editorial transition archived_published']);
    $hero = Paragraph::create(['type' => 'hero_bundle', 'pb_content_title' => 'Old']);
    $hero->save();
    $archived = Node::create([
      'type' => 'landing',
      'title' => 'Archived',
      'moderation_state' => 'archived',
      'apex_sections' => [$hero],
    ]);
    $archived->save();

    $commands = $this->submitBuild(Node::load($archived->id()));
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertStringContainsString('may not save it as a draft', (string) $commands[0]['message']);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();
    $page = Node::load($archived->id());
    $this->assertSame('archived', $page->get('moderation_state')->value);
    $this->assertSame('Old', $this->headline($page));
    $this->assertSame(1, $this->revisionCount($page));

    // A new page in a workflow that starts published has no other way either.
    $this->logInEditor(['use editorial transition publish']);
    $commands = $this->submitBuild(Node::create(['type' => 'landing']));
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertSame([], $storage->loadByProperties(['title' => 'Built page']));
    $this->assertCount(1, Paragraph::loadMultiple(), 'No section was left behind.');
  }

  /**
   * The editor is told when a section was saved without its list.
   */
  public function testMissingListIsReported(): void {
    // Views is not installed here, so no View can be made.
    $pattern = new VvjPattern('vvja', 'Accordion', 'purpose', 'default', NULL, TRUE);
    $validator = $this->createStub(SpecValidatorInterface::class);
    $validator->method('validate')->willReturn(new PageSpec([
      new SectionSpec('hero_bundle', [], [], new ViewSpec($pattern, 'event', 6)),
    ]));
    $this->container->set('apex_builder_compose.spec_validator', $validator);

    $commands = $this->submitBuild(Node::create(['type' => 'landing']));

    $this->assertSame('redirect', $commands[0]['command'] ?? NULL);
    $warnings = $this->container->get('messenger')->messagesByType('warning');
    $this->assertCount(1, $warnings);
    $this->assertStringContainsString('event Accordion (apex_compose_event_vvja_6)', (string) $warnings[0]);
  }

  /**
   * A workflow that starts published neither publishes nor blocks a build.
   */
  public function testModeratedPagesFollowTheSameRules(): void {
    $this->moderateStartingPublished();
    $permissions = [
      'access content',
      'create landing content',
      'edit any landing content',
      'use apex builder ai compose',
      'use editorial transition create_new_draft',
    ];
    $this->setCurrentUser($this->createUser([
      ...$permissions,
      'use editorial transition publish',
    ]));

    $control = Node::create(['type' => 'landing', 'title' => 'Control', 'status' => 0]);
    $control->save();
    $this->assertTrue(Node::load($control->id())->isPublished(), 'Control: the workflow publishes a new page by itself.');

    $page = $this->pressBuild(Node::create(['type' => 'landing']));
    $this->assertFalse($page->isPublished());
    $this->assertSame('draft', $page->get('moderation_state')->value);

    // The control page is live; a rebuild must not take it offline.
    $page->setTitle('Other')->save();
    $rebuilt = $this->pressBuild(Node::load($control->id()));
    $this->assertSame($control->id(), $rebuilt->id());
    $this->assertTrue($rebuilt->isPublished());
    $this->assertSame('published', $rebuilt->get('moderation_state')->value);
    $this->assertSame(2, $this->revisionCount($rebuilt));

    // An editor who may only create drafts leaves the live page as it is.
    $this->setCurrentUser($this->createUser($permissions));
    $hero = Paragraph::create(['type' => 'hero_bundle', 'pb_content_title' => 'Live']);
    $hero->save();
    $rebuilt->set('apex_sections', [$hero])->setTitle('Live page')->save();
    $this->pressBuild(Node::load($control->id()), pending: TRUE);
    $live = Node::load($control->id());
    $this->assertTrue($live->isPublished());
    $this->assertSame('Live page', $live->label());
    $this->assertSame('Live', $live->get('apex_sections')->referencedEntities()[0]->get('pb_content_title')->value);
  }

  /**
   * Build does not undo what someone saved while the form was open.
   */
  public function testPageChangedSinceOpenedIsRefused(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $storage->create(['type' => 'landing', 'title' => 'Live page', 'status' => 1]);
    $node->save();
    $opened = $storage->loadUnchanged($node->id());

    $other = $storage->loadUnchanged($node->id());
    $other->setUnpublished()->setNewRevision();
    $other->save();
    $count = $this->revisionCount($node);

    $commands = $this->submitBuild(clone $opened);
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertStringContainsString('someone changed it', (string) $commands[0]['message']);
    $this->assertSame($count, $this->revisionCount($node), 'Nothing was saved.');
    $this->assertFalse($storage->loadUnchanged($node->id())->isPublished());

    // A save without a new revision counts as well.
    $opened = $storage->loadUnchanged($node->id());
    $other = $storage->loadUnchanged($node->id());
    $other->setTitle('Title of a colleague')->setNewRevision(FALSE);
    $other->setChangedTime($opened->getChangedTime() + 60)->save();
    $this->assertSame($opened->getRevisionId(), $storage->loadUnchanged($node->id())->getRevisionId(), 'Control: no new revision.');
    $commands = $this->submitBuild(clone $opened);
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertSame($count, $this->revisionCount($node), 'Nothing was saved.');
    $this->assertSame('Title of a colleague', $storage->loadUnchanged($node->id())->label());

    // Control: the same build works on the version saved last.
    $this->assertFalse($this->pressBuild($storage->loadUnchanged($node->id()))->isPublished());
  }

  /**
   * Build without another click first: the form already holds the newest page.
   *
   * Core does not cache the form then and loads the page again, so only the
   * time in the form tells that it is not the version the editor saw.
   */
  public function testFormWithTheNewestPageIsRefusedToo(): void {
    $this->enableTranslation();
    $node = $this->startTranslation();
    $node->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');

    foreach (['en', 'fr'] as $langcode) {
      foreach ([TRUE, FALSE] as $newRevision) {
        $case = $langcode . ($newRevision ? ', new revision' : ', same revision');
        $opened = (int) $storage->loadUnchanged($node->id())->getTranslation($langcode)->getChangedTime();
        $other = $storage->loadUnchanged($node->id())->getTranslation($langcode);
        $other->setTitle("Colleague, $case")->setNewRevision($newRevision);
        $other->setChangedTime($opened + 60)->save();
        $count = $this->revisionCount($node);

        foreach ([(string) $opened, ''] as $posted) {
          $commands = $this->submitBuild($storage->loadUnchanged($node->id()), ['langcode' => $langcode], openedChanged: $posted);
          $this->assertSame('message', $commands[0]['command'] ?? NULL, $case);
          $this->assertStringContainsString('someone changed it', (string) $commands[0]['message']);
          $this->assertSame($count, $this->revisionCount($node), 'Nothing was saved.');
          $this->assertSame("Colleague, $case", $storage->loadUnchanged($node->id())->getTranslation($langcode)->label());
        }
      }

      // Control: the same build works with the time of the newest version.
      $commands = $this->submitBuild($storage->loadUnchanged($node->id()), ['langcode' => $langcode]);
      $this->assertSame('redirect', $commands[0]['command'] ?? NULL, $langcode);
    }
  }

  /**
   * A draft deleted while its form was open does not change the live page.
   */
  public function testDeletedDraftIsNotBuiltOnTheLivePage(): void {
    $this->moderateStartingPublished();
    $this->logInEditor([
      'use editorial transition create_new_draft',
      'use editorial transition publish',
    ]);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $storage->create(['type' => 'landing', 'title' => 'Live page', 'moderation_state' => 'published']);
    $node->setChangedTime(1000)->save();
    $draft = $storage->loadUnchanged($node->id());
    $draft->setTitle('Draft')->set('moderation_state', 'draft')->setNewRevision();
    $draft->setChangedTime(2000)->save();
    $this->assertFalse($draft->isDefaultRevision(), 'Control: a pending draft.');
    $storage->deleteRevision($draft->getRevisionId());

    $commands = $this->submitBuild($storage->loadUnchanged($node->id()), openedChanged: '2000');
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertStringContainsString('someone changed it', (string) $commands[0]['message']);
    $this->assertSame(1, $this->revisionCount($node), 'Nothing was saved.');
    $this->assertSame('Live page', $storage->loadUnchanged($node->id())->label());
  }

  /**
   * Shared sections added to a draft are announced for when it is published.
   */
  public function testSharedSectionsAddedToDraftAreAnnounced(): void {
    $this->enableTranslation();
    $this->moderateStartingPublished();
    $this->logInEditor(['use editorial transition create_new_draft']);
    $node = $this->startTranslation();
    $node->save();
    FieldConfig::loadByName('node', 'landing', 'apex_sections')->setTranslatable(FALSE)->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');

    $commands = $this->submitBuild($storage->loadUnchanged($node->id()), ['langcode' => 'en'], 'apex_compose_append');

    $this->assertSame('redirect', $commands[0]['command'] ?? NULL, print_r($commands, TRUE));
    $messages = implode(' ', $this->container->get('messenger')->messagesByType('status'));
    $this->assertStringContainsString('The live page has not changed.', $messages);
    $this->assertStringContainsString('When this draft is published', $messages);
    $this->assertStringNotContainsString('were added to every language', $messages);
    $this->assertCount(1, $storage->loadUnchanged($node->id())->get('apex_sections'), 'The live page keeps its section.');
  }

  /**
   * Under Content Moderation a newer draft of the same page counts too.
   */
  public function testNewerDraftIsNotOverwritten(): void {
    $this->moderateStartingPublished();
    $this->logInEditor([
      'use editorial transition create_new_draft',
      'use editorial transition publish',
    ]);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $storage->create(['type' => 'landing', 'title' => 'Live page', 'moderation_state' => 'published']);
    $node->save();
    $opened = $storage->loadUnchanged($node->id());

    $draft = $storage->loadUnchanged($node->id());
    $draft->setTitle('Draft of a colleague')->set('moderation_state', 'draft')->setNewRevision();
    $draft->save();
    $this->assertFalse($draft->isDefaultRevision(), 'Control: a pending draft.');
    $count = $this->revisionCount($node);

    $commands = $this->submitBuild(clone $opened);
    $this->assertSame('message', $commands[0]['command'] ?? NULL);
    $this->assertStringContainsString('someone changed it', (string) $commands[0]['message']);
    $this->assertSame($count, $this->revisionCount($node), 'Nothing was saved.');
  }

  /**
   * Rebuilding an existing page creates a revision holding the old sections.
   */
  public function testRebuildCreatesNewRevision(): void {
    $hero = Paragraph::create(['type' => 'hero_bundle', 'pb_content_title' => 'Hand made']);
    $hero->save();
    $node = Node::create([
      'type' => 'landing',
      'title' => 'Finished page',
      'apex_sections' => [$hero],
    ]);
    $node->save();
    // Control: the counter sees a revision when one is made.
    $this->assertSame(1, $this->revisionCount($node));
    $node->setNewRevision();
    $node->save();
    $this->assertSame(2, $this->revisionCount($node), 'Control: a new revision is counted.');

    $page = $this->pressBuild(Node::load($node->id()));

    $this->assertSame($node->id(), $page->id(), 'Control: the same page was rebuilt.');
    $this->assertSame(3, $this->revisionCount($page), 'Rebuilding a page creates a new revision.');
    $this->assertTrue($page->isPublished(), 'A published page stays published.');
    $this->assertSame('AI Compose replaced the sections of the page.', $page->getRevisionLogMessage());
    $this->assertSame((int) $this->container->get('current_user')->id(), (int) $page->getRevisionUserId());
    $this->assertSame([], $this->container->get('messenger')->all(), 'No draft message for an existing page.');

    // An unpublished page stays unpublished.
    $page->setUnpublished()->save();
    $page = $this->pressBuild(Node::load($node->id()));
    $this->assertFalse($page->isPublished());
  }

}
