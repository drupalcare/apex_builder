<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Kernel;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Exception\PageRefusedException;
use Drupal\apex_builder_compose\Exception\TextFormatRefusedException;
use Drupal\apex_builder_compose\PageRefusal;
use Drupal\apex_builder_compose\Service\Compose\ComposeEngine;
use Drupal\apex_builder_compose\Service\Media\PlaceholderMediaProviderInterface;
use Drupal\apex_builder_compose\Service\Registry\FieldClassifier;
use Drupal\apex_builder_compose\Service\Vvj\ViewBlockFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the compose engine builds the paragraph tree from a page spec.
 */
#[Group('apex_builder_compose')]
#[RunTestsInSeparateProcesses]
final class ComposeEngineTest extends KernelTestBase {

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

    // The fallback format (plain_text) and filter.settings, as on a real site.
    $this->installConfig(['filter']);
    // A restricting basic_html, as core's standard profile ships it.
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic',
      'weight' => -10,
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<p> <a href> <strong> <em>'],
        ],
      ],
    ])->save();
    // An unrestricted format: no HTML restrictor at all.
    FilterFormat::create([
      'format' => 'full_html',
      'name' => 'Full',
      'weight' => -20,
    ])->save();

    // Burn uid 1, which bypasses every permission check.
    $this->createUser();

    // Paragraph bundles: a hero (text + link) and an accordion (container).
    ParagraphsType::create(['id' => 'hero', 'label' => 'Hero'])->save();
    ParagraphsType::create(['id' => 'acc', 'label' => 'Accordion'])->save();
    ParagraphsType::create(['id' => 'acc_item', 'label' => 'Item'])->save();
    $this->paragraphField('hero', 'h_title', 'string');
    $this->paragraphField('hero', 'h_body', 'text_long');
    $this->paragraphField('hero', 'h_link', 'link');
    $this->paragraphField('acc', 'a_items', 'entity_reference_revisions', ['target_type' => 'paragraph']);
    $this->paragraphField('acc_item', 'i_title', 'string');
    $this->paragraphField('acc_item', 'i_body', 'entity_reference_revisions', ['target_type' => 'paragraph']);

    // Landing node type with the real host field.
    NodeType::create(['type' => 'landing', 'name' => 'Landing'])->save();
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
  }

  /**
   * Adds a field to a paragraph bundle.
   *
   * @param string $bundle
   *   The paragraph bundle.
   * @param string $name
   *   The field machine name.
   * @param string $type
   *   The field type.
   * @param array<string, mixed> $storageSettings
   *   Extra storage settings.
   * @param array<string, mixed> $fieldSettings
   *   Extra field (instance) settings.
   */
  private function paragraphField(string $bundle, string $name, string $type, array $storageSettings = [], array $fieldSettings = []): void {
    FieldStorageConfig::create([
      'entity_type' => 'paragraph',
      'field_name' => $name,
      'type' => $type,
      'settings' => $storageSettings,
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'entity_type' => 'paragraph',
      'field_name' => $name,
      'bundle' => $bundle,
      'settings' => $fieldSettings,
    ])->save();
  }

  /**
   * Builds the engine under test, composing as the given account.
   *
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account the engine composes as. NULL means an editor who may use
   *   basic_html.
   *
   * @return \Drupal\apex_builder_compose\Service\Compose\ComposeEngine
   *   The engine.
   */
  private function engine(?AccountInterface $account = NULL): ComposeEngine {
    return new ComposeEngine(
      $this->container->get('entity_type.manager'),
      new FieldClassifier(),
      $this->createMock(PlaceholderMediaProviderInterface::class),
      $this->createMock(ViewBlockFactoryInterface::class),
      $this->container->get('entity_field.manager'),
      $account ?? $this->createUser(['use text format basic_html']),
    );
  }

  /**
   * Counts the paragraph entities in storage.
   *
   * @return int
   *   The number of saved paragraphs.
   */
  private function paragraphCount(): int {
    return (int) $this->container->get('entity_type.manager')
      ->getStorage('paragraph')
      ->getQuery()
      ->accessCheck(FALSE)
      ->count()
      ->execute();
  }

  /**
   * A spec builds the expected paragraph tree onto the node.
   */
  public function testComposesParagraphTree(): void {
    $spec = new PageSpec([
      new SectionSpec('hero', [
        'h_title' => 'Welcome',
        'h_body' => 'Intro copy.',
        'h_link' => 'Get started',
      ]),
      new SectionSpec('acc', [], [
        'a_items' => [
          new SectionSpec('acc_item', ['i_title' => 'Starter'], [
            'i_body' => [new SectionSpec('hero', ['h_title' => 'Nested'])],
          ]),
        ],
      ]),
    ]);

    $node = Node::create(['type' => 'landing', 'title' => 'Page']);
    $this->engine()->compose($spec, $node);

    $sections = $node->get('apex_sections')->referencedEntities();
    $this->assertCount(2, $sections);

    // Hero: text + rich text (format) + link (title, no destination).
    $hero = $sections[0];
    $this->assertSame('hero', $hero->bundle());
    $this->assertSame('Welcome', $hero->get('h_title')->value);
    $this->assertSame('Intro copy.', $hero->get('h_body')->value);
    $this->assertSame('basic_html', $hero->get('h_body')->format);
    $this->assertSame('Get started', $hero->get('h_link')->title);
    $this->assertSame('route:<nolink>', $hero->get('h_link')->uri);

    // Accordion → item → nested hero.
    $item = $sections[1]->get('a_items')->referencedEntities()[0];
    $this->assertSame('acc_item', $item->bundle());
    $this->assertSame('Starter', $item->get('i_title')->value);
    $nested = $item->get('i_body')->referencedEntities()[0];
    $this->assertSame('hero', $nested->bundle());
    $this->assertSame('Nested', $nested->get('h_title')->value);
  }

  /**
   * A new page is unpublished whatever the caller asked for.
   *
   * The rule lives here because the AI Bridge calls the engine directly.
   * Content Moderation sets the status from the state on save, so status 0
   * alone does not hold in a workflow that starts published.
   */
  public function testNewPageIsAlwaysUnpublished(): void {
    $spec = new PageSpec([new SectionSpec('hero', ['h_title' => 'One'])]);
    $node = Node::create(['type' => 'landing', 'title' => 'Page', 'status' => 1]);
    $this->engine()->compose($spec, $node);
    $this->assertFalse(Node::load($node->id())->isPublished());

    $this->enableModules(['workflows', 'content_moderation']);
    $this->installEntitySchema('content_moderation_state');
    $workflow = $this->createEditorialWorkflow();
    $configuration = $workflow->getTypePlugin()->getConfiguration();
    $configuration['default_moderation_state'] = 'published';
    $workflow->getTypePlugin()->setConfiguration($configuration);
    $this->addEntityTypeAndBundleToWorkflow($workflow, 'node', 'landing');
    $control = Node::create(['type' => 'landing', 'title' => 'Control', 'status' => 0]);
    $control->save();
    $this->assertTrue(Node::load($control->id())->isPublished(), 'Control: the workflow publishes a new page by itself.');

    // The service itself, wired as on a site.
    $this->enableModules(['apex_ai_gateway', 'apex_builder_ai', 'apex_builder_compose']);
    $this->setCurrentUser($this->createUser(['use editorial transition create_new_draft']));
    $node = Node::create(['type' => 'landing', 'title' => 'Bridge page', 'status' => 0]);
    $this->container->get('apex_builder_compose.compose_engine')->compose($spec, $node);
    $page = Node::load($node->id());
    $this->assertFalse($page->isPublished());
    $this->assertSame('draft', $page->get('moderation_state')->value);

    // Without the draft transition nothing is saved at all.
    $this->setCurrentUser($this->createUser(['use editorial transition publish']));
    $before = $this->paragraphCount();
    $node = Node::create(['type' => 'landing', 'title' => 'Refused', 'status' => 0]);
    try {
      $this->container->get('apex_builder_compose.compose_engine')->compose($spec, $node);
      $this->fail('Compose must refuse an account that may not make a draft.');
    }
    catch (PageRefusedException $e) {
      $this->assertSame(PageRefusal::NoDraft, $e->reason);
    }
    $this->assertTrue($node->isNew());
    $this->assertSame($before, $this->paragraphCount());
  }

  /**
   * The engine names the lists it could not make, for the last page only.
   */
  public function testReportsSectionsWithoutTheirList(): void {
    $pattern = new VvjPattern('vvja', 'Accordion', 'purpose', 'default', NULL, TRUE);
    // The view factory is a mock that returns NULL: no View.
    $engine = $this->engine();
    $engine->compose(new PageSpec([
      new SectionSpec('hero', [], [], new ViewSpec($pattern, 'event', 6)),
    ]), Node::create(['type' => 'landing', 'title' => 'Page']));
    $this->assertSame(['event Accordion (apex_compose_event_vvja_6)'], $engine->missingLists());

    $engine->compose(
      new PageSpec([new SectionSpec('hero', ['h_title' => 'One'])]),
      Node::create(['type' => 'landing', 'title' => 'Page']),
    );
    $this->assertSame([], $engine->missingLists());
  }

  /**
   * Append adds sections after existing ones; replace overwrites them.
   */
  public function testAppendVersusReplace(): void {
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);

    $this->engine()->compose(new PageSpec([new SectionSpec('hero', ['h_title' => 'One'])]), $node);
    $this->assertCount(1, $node->get('apex_sections')->referencedEntities());

    $this->engine()->compose(new PageSpec([new SectionSpec('hero', ['h_title' => 'Two'])]), $node, TRUE);
    $this->assertCount(2, $node->get('apex_sections')->referencedEntities());

    $this->engine()->compose(new PageSpec([new SectionSpec('hero', ['h_title' => 'Fresh'])]), $node);
    $sections = $node->get('apex_sections')->referencedEntities();
    $this->assertCount(1, $sections);
    $this->assertSame('Fresh', $sections[0]->get('h_title')->value);
  }

  /**
   * A user who may not use basic_html gets a format they may use.
   *
   * The control is the paragraph-tree test above: the same spec composed as an
   * editor with basic_html stores basic_html, so the format really follows the
   * account rather than being fixed.
   */
  public function testFormatFollowsTheAccount(): void {
    $account = $this->createUser([]);
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);
    $this->engine($account)->compose(
      new PageSpec([new SectionSpec('hero', ['h_body' => 'Intro copy.'])]),
      $node,
    );

    $hero = $node->get('apex_sections')->referencedEntities()[0];
    $format = $hero->get('h_body')->format;
    $this->assertNotSame('basic_html', $format);
    $this->assertSame('plain_text', $format);
    $this->assertTrue(
      FilterFormat::load($format)->access('use', $account),
      'The stored format must be one the composing account may use.',
    );
  }

  /**
   * An unrestricted format never carries composed copy.
   *
   * The account may use full_html (lower weight, so first in its list) but not
   * basic_html; the copy must land in a restricting format, not full_html.
   */
  public function testNeverPicksAnUnrestrictedFormat(): void {
    $account = $this->createUser(['use text format full_html']);
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);
    $this->engine($account)->compose(
      new PageSpec([new SectionSpec('hero', ['h_body' => 'Intro copy.'])]),
      $node,
    );

    $hero = $node->get('apex_sections')->referencedEntities()[0];
    $this->assertSame('plain_text', $hero->get('h_body')->format);
  }

  /**
   * A field that allows no format the account may use is refused up front.
   *
   * The refusal happens before anything is saved, so a refused compose leaves
   * no orphan paragraphs behind.
   */
  public function testRefusesWhenTheFieldAllowsNoUsableFormat(): void {
    ParagraphsType::create(['id' => 'strict', 'label' => 'Strict'])->save();
    $this->paragraphField('strict', 's_body', 'text_long', [], [
      'allowed_formats' => ['basic_html'],
    ]);
    $account = $this->createUser([]);
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);
    $spec = new PageSpec([
      new SectionSpec('hero', ['h_title' => 'Saved first if nothing checks']),
      new SectionSpec('strict', ['s_body' => 'Copy.']),
    ]);

    try {
      $this->engine($account)->compose($spec, $node);
      $this->fail('Compose must refuse a field with no usable text format.');
    }
    catch (TextFormatRefusedException $e) {
      $this->assertStringContainsString('s_body', $e->getMessage());
    }
    $this->assertSame(0, $this->paragraphCount());
    $this->assertTrue($node->isNew());
  }

  /**
   * The field's allowed formats are honoured for an account that may use more.
   */
  public function testHonoursTheFieldsAllowedFormats(): void {
    ParagraphsType::create(['id' => 'strict', 'label' => 'Strict'])->save();
    $this->paragraphField('strict', 's_body', 'text_long', [], [
      'allowed_formats' => ['plain_text'],
    ]);
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);
    $this->engine()->compose(
      new PageSpec([new SectionSpec('strict', ['s_body' => 'Copy.'])]),
      $node,
    );

    $section = $node->get('apex_sections')->referencedEntities()[0];
    $this->assertSame('plain_text', $section->get('s_body')->format);
  }

  /**
   * A nested child keeps its own field's format; the parent keeps basic_html.
   *
   * The parent is a container with a rich-text field the account may use
   * basic_html for. Its child allows only plain_text, so each section must
   * resolve its format from its own field, not inherit the parent's.
   */
  public function testNestedChildResolvesItsOwnFormat(): void {
    ParagraphsType::create(['id' => 'wrap', 'label' => 'Wrap'])->save();
    ParagraphsType::create(['id' => 'leaf', 'label' => 'Leaf'])->save();
    $this->paragraphField('wrap', 'w_body', 'text_long');
    $this->paragraphField('wrap', 'w_items', 'entity_reference_revisions', ['target_type' => 'paragraph']);
    $this->paragraphField('leaf', 'l_body', 'text_long', [], [
      'allowed_formats' => ['plain_text'],
    ]);
    $spec = new PageSpec([
      new SectionSpec('wrap', ['w_body' => 'Parent copy.'], [
        'w_items' => [new SectionSpec('leaf', ['l_body' => 'Child copy.'])],
      ]),
    ]);
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);
    $this->engine()->compose($spec, $node);

    $parent = $node->get('apex_sections')->referencedEntities()[0];
    $this->assertSame('basic_html', $parent->get('w_body')->format);
    $child = $parent->get('w_items')->referencedEntities()[0];
    $this->assertSame('plain_text', $child->get('l_body')->format);
  }

  /**
   * The preflight answers whether any filtered format is usable at all.
   *
   * With the fallback moved to an unrestricted format, an account with no
   * format permission is left with only that one, which never carries
   * composed copy. The control is the same account under the default
   * fallback (plain_text), which every account may use.
   */
  public function testPreflightReportsNoUsableFilteredFormat(): void {
    $account = $this->createUser([]);
    $this->assertTrue($this->engine($account)->hasUsableTextFormat());

    $this->config('filter.settings')->set('fallback_format', 'full_html')->save();
    // The access handler caches per account; the control above filled it.
    $this->container->get('entity_type.manager')
      ->getAccessControlHandler('filter_format')
      ->resetCache();
    $this->assertFalse($this->engine($account)->hasUsableTextFormat());
  }

  /**
   * Every text-bearing field, top level and nested, composes in one pass.
   *
   * The engine's fieldValue() throws a LogicException for a rich-text field
   * whose format was not resolved up front. Only $section->fields writes
   * text: the image slots set media references and the view fill sets a
   * viewsreference. This pins that every text-bearing type, including in a
   * nested child, was resolved before the first save.
   */
  public function testEveryTextBearingFieldComposes(): void {
    // Two bundles, so the nested fields are not already resolved under the
    // top-level bundle's "bundle:field" keys.
    $fields = [];
    foreach (['top', 'kid'] as $bundle) {
      ParagraphsType::create(['id' => $bundle, 'label' => $bundle])->save();
      $this->paragraphField($bundle, $bundle . '_long', 'text_long');
      $this->paragraphField($bundle, $bundle . '_text', 'text');
      $this->paragraphField($bundle, $bundle . '_string', 'string');
      $this->paragraphField($bundle, $bundle . '_string_long', 'string_long');
      $this->paragraphField($bundle, $bundle . '_link', 'link');
      $fields[$bundle] = [
        $bundle . '_long' => 'Long copy.',
        $bundle . '_text' => 'Short copy.',
        $bundle . '_string' => 'Plain.',
        $bundle . '_string_long' => 'Plain long.',
        $bundle . '_link' => 'Read more',
      ];
    }
    $this->paragraphField('top', 'top_kids', 'entity_reference_revisions', ['target_type' => 'paragraph']);
    $node = Node::create(['type' => 'landing', 'title' => 'Page']);

    $this->engine()->compose(new PageSpec([
      new SectionSpec('top', $fields['top'], [
        'top_kids' => [new SectionSpec('kid', $fields['kid'])],
      ]),
    ]), $node);

    $top = $node->get('apex_sections')->referencedEntities()[0];
    $kid = $top->get('top_kids')->referencedEntities()[0];
    foreach (['top' => $top, 'kid' => $kid] as $bundle => $paragraph) {
      $this->assertSame('basic_html', $paragraph->get($bundle . '_long')->format, $bundle);
      $this->assertSame('basic_html', $paragraph->get($bundle . '_text')->format, $bundle);
      $this->assertSame('Long copy.', $paragraph->get($bundle . '_long')->value, $bundle);
      $this->assertSame('Plain.', $paragraph->get($bundle . '_string')->value, $bundle);
      $this->assertSame('Plain long.', $paragraph->get($bundle . '_string_long')->value, $bundle);
      $this->assertSame('Read more', $paragraph->get($bundle . '_link')->title, $bundle);
    }
    $this->assertSame(2, $this->paragraphCount());
  }

  /**
   * A node without the sections field is rejected.
   */
  public function testMissingHostFieldThrows(): void {
    NodeType::create(['type' => 'plain', 'name' => 'Plain'])->save();
    $node = Node::create(['type' => 'plain', 'title' => 'No field']);

    $this->expectException(\InvalidArgumentException::class);
    $this->engine()->compose(new PageSpec([new SectionSpec('hero', ['h_title' => 'x'])]), $node);
  }

}
