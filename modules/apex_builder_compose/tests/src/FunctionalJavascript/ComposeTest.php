<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\FunctionalJavascript;

use Drupal\apex_builder_ai_test\StubAiGateway;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Browser test for AI Compose on a landing page: generate, preview, build.
 *
 * Uses the stub AI gateway (apex_builder_ai_test), which returns a one-section
 * "hero_bundle" page for the APEX Compose prompt. The test creates that
 * paragraph bundle so the bundle registry validates it and the compose engine
 * can build it — exercising the whole interactive path the unit/kernel tests
 * cannot: type a brief, Generate, see the preview section, Build, and confirm
 * the landing page is saved with the composed paragraph — plus the failure
 * path, where a provider error surfaces a safe categorized message and leaks
 * no raw provider detail.
 */
#[Group('apex_builder')]
#[Group('apex_builder_javascript')]
#[RunTestsInSeparateProcesses]
final class ComposeTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_builder_landing_page',
    'apex_builder_compose',
    // Swaps the AI gateway for the deterministic stub.
    'apex_builder_ai_test',
    'paragraphs',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The stub composes a single "hero_bundle" section with pb_content_title
    // and pb_content_body. Create that bundle (string / string_long fields both
    // classify as fillable Text) so the registry exposes it and the engine can
    // write it. No text format is needed, keeping the fixture self-contained.
    ParagraphsType::create(['id' => 'hero_bundle', 'label' => 'Hero'])->save();
    $this->addParagraphField('pb_content_title', 'string');
    $this->addParagraphField('pb_content_body', 'string_long');

    // A form display so the paragraph subform renders on the node edit form.
    \Drupal::service('entity_display.repository')
      ->getFormDisplay('paragraph', 'hero_bundle')
      ->setComponent('pb_content_title', ['type' => 'string_textfield'])
      ->setComponent('pb_content_body', ['type' => 'string_textarea'])
      ->save();
  }

  /**
   * Generate drafts a page, and Build saves it with the composed paragraph.
   */
  public function testComposeBuildsLandingPage(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai compose',
      'create apex_landing_page content',
      'edit own apex_landing_page content',
      'access content',
    ]));

    $this->drupalGet('node/add/apex_landing_page');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    // The AI Compose panel is present.
    $assert->pageTextContains('AI Compose');

    $page->fillField('apex_compose_brief', 'A landing page for Ember & Oak, a coffee roaster.');
    $page->find('css', '.apex-builder-compose__generate')->click();

    // The preview renders the drafted hero section and its copy.
    $assert->waitForElement('css', '.apex-builder-compose__section');
    $assert->pageTextContains('Stub headline');
    $assert->pageTextContains('Stub intro copy.');

    // A title is required before building the page.
    $page->fillField('title[0][value]', 'Ember and Oak');
    $page->find('css', '.apex-builder-compose__build')->click();

    // Build saves the node and redirects to its edit form.
    $this->assertJsCondition('/\/node\/\d+\/edit/.test(window.location.pathname)');

    // The landing page now holds exactly the composed hero paragraph.
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    $nodes = $storage->loadByProperties(['title' => 'Ember and Oak']);
    $this->assertCount(1, $nodes);
    $node = reset($nodes);
    $this->assertInstanceOf(NodeInterface::class, $node);
    $sections = $node->get('apex_sections')->referencedEntities();
    $this->assertCount(1, $sections);
    $this->assertSame('hero_bundle', $sections[0]->bundle());
    $this->assertSame('Stub headline', $sections[0]->get('pb_content_title')->value);
    $this->assertSame('Stub intro copy.', $sections[0]->get('pb_content_body')->value);
  }

  /**
   * Build leaves a new page unpublished; building again adds a revision.
   */
  public function testBuildLeavesDraftAndKeepsRevisions(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai compose',
      'create apex_landing_page content',
      'edit own apex_landing_page content',
      'view own unpublished content',
      'access content',
    ]));
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $revisions = static fn (): int => (int) $storage->getQuery()
      ->allRevisions()
      ->accessCheck(FALSE)
      ->condition('type', 'apex_landing_page')
      ->count()
      ->execute();

    $this->drupalGet('node/add/apex_landing_page');
    $page->fillField('apex_compose_brief', 'A landing page for a coffee roaster.');
    $page->find('css', '.apex-builder-compose__generate')->click();
    $this->assertNotNull($assert->waitForElement('css', '.apex-builder-compose__section'));
    $page->fillField('title[0][value]', 'Draft page');
    $page->find('css', '.apex-builder-compose__build')->click();
    $this->assertJsCondition('/\/node\/\d+\/edit/.test(window.location.pathname)');

    $nodes = $storage->loadByProperties(['title' => 'Draft page']);
    $this->assertCount(1, $nodes);
    $node = reset($nodes);
    $this->assertInstanceOf(NodeInterface::class, $node);
    $this->assertFalse($node->isPublished(), 'A newly built page is unpublished.');
    $this->assertSame(1, $revisions());

    $page->fillField('apex_compose_brief', 'The same page again.');
    $page->find('css', '.apex-builder-compose__generate')->click();
    $this->assertNotNull($assert->waitForElement('css', '.apex-builder-compose__section'));
    // Marks this page load, so the wait below sees the reload after Build.
    $this->getSession()->executeScript('window.apexBeforeBuild = true;');
    $page->find('css', '.apex-builder-compose__build')->click();
    $this->assertJsCondition('window.apexBeforeBuild === undefined && document.readyState === "complete"');
    $this->assertSame(2, $revisions(), 'Building an existing page creates a new revision.');
  }

  /**
   * A provider failure surfaces a categorized message and leaks no detail.
   */
  public function testGenerateSurfacesCategorizedErrorWithoutLeak(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai compose',
      'create apex_landing_page content',
      'access content',
    ]));

    $this->drupalGet('node/add/apex_landing_page');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    // The sentinel brief makes the stub throw a classified quota failure.
    $page->fillField('apex_compose_brief', StubAiGateway::FAIL_TRIGGER);
    $page->find('css', '.apex-builder-compose__generate')->click();

    // The editor sees the categorized, actionable message...
    $this->assertNotNull(
      $assert->waitForElement('css', '.messages--error'),
      'An error message is shown.',
    );
    $assert->pageTextContains('busy or out of quota');

    // ...and never the raw provider detail — endpoint, canary, or status code.
    $assert->pageTextNotContains('APEX_STUB_CANARY');
    $assert->pageTextNotContains('leak.invalid');
    $assert->pageTextNotContains('429');

    // The failed generate produced no preview.
    $assert->elementNotExists('css', '.apex-builder-compose__section');
  }

  /**
   * Creates a paragraph field on the hero_bundle test bundle.
   *
   * @param string $name
   *   The field machine name.
   * @param string $type
   *   The field type.
   */
  private function addParagraphField(string $name, string $type): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'paragraph',
      'type' => $type,
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'paragraph',
      'bundle' => 'hero_bundle',
      'label' => ucfirst(str_replace('_', ' ', $name)),
    ])->save();
  }

}
