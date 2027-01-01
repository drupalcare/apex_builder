<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\taxonomy\Entity\Term;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Browser tests for the AI Studio panel: generate, fill, and skip.
 *
 * Uses the stub AI gateway (apex_builder_ai_test) so the flow runs without a
 * provider. Verifies the interactive path the unit/kernel tests cannot: click
 * Generate, see the preview, Accept, and confirm the field is filled — and that
 * a checked "Skip" field is left out.
 */
#[Group('apex_builder_assist')]
#[Group('apex_builder_javascript')]
#[RunTestsInSeparateProcesses]
final class AiStudioTest extends WebDriverTestBase {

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
    'apex_builder_article',
    'apex_builder_assist',
    'apex_builder_ai_test',
    // The article's form display is optional config: it installs only when
    // every field instance and referenced type exists. 'path' now arrives via
    // the parent apex_builder dependency; 'apex_builder_person' provides
    // node.type.apex_person, which the apex_author reference field (and thus
    // the form display) depends on.
    'apex_builder_person',
  ];

  /**
   * Generate drafts a field, Accept fills it, and a skipped field is omitted.
   */
  public function testGenerateFillAndSkip(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai assist',
      'create apex_article content',
      'access content',
    ]));

    $this->drupalGet('node/add/apex_article');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    // The AI Studio panel and its Skip-fields control are present.
    $assert->pageTextContains('AI Studio');
    $assert->pageTextContains('Skip fields');

    $page->fillField('apex_studio_brief', 'A test article about coffee.');
    $page->find('css', '.apex-builder-studio__generate')->click();

    // The draft preview appears with the stubbed body.
    $assert->waitForElement('css', '.apex-builder-studio__preview-item');
    $assert->pageTextContains('Stub apex body.');

    // Accept applies it to the real Body field.
    $page->find('css', '.apex-builder-studio__action--accept')->click();
    $assert->waitForElementRemoved('css', '.apex-builder-studio__preview-item');
    $body = $page->find('css', '[name="apex_body[0][value]"]');
    $this->assertNotNull($body);
    $this->assertStringContainsString('Stub apex body.', (string) $body->getValue());

    // Now skip the Summary field and regenerate: it must not be drafted.
    $this->getSession()->getPage()->find('css', '.apex-builder-studio__skip summary')->click();
    $page->checkField('apex_studio_skip[apex_summary]');
    $page->find('css', '.apex-builder-studio__generate')->click();
    $assert->waitForElement('css', '.apex-builder-studio__preview-item');
    $assert->pageTextNotContains('Stub apex summary.');
  }

  /**
   * A free-tagging taxonomy suggestion previews and fills the Tags field.
   */
  public function testTaxonomySuggestionFillsTagField(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai assist',
      'create apex_article content',
      'access content',
    ]));

    $this->drupalGet('node/add/apex_article');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    $page->fillField('apex_studio_brief', 'An article about single-origin coffee.');
    $page->find('css', '.apex-builder-studio__generate')->click();

    // The preview lists the stubbed free-tagging suggestion for Tags. The stub
    // proposes "Stub tag"; the tagger auto-creates it in apex_tx_tags.
    $assert->waitForElement('css', '.apex-builder-studio__preview-item');
    $assert->pageTextContains('Stub tag');

    // Accept writes it into the autocomplete-tags input as "name (id)".
    $page->find('css', '.apex-builder-studio__action--accept')->click();
    $assert->waitForElementRemoved('css', '.apex-builder-studio__preview-item');
    $tags = $page->find('css', 'input[name="apex_tags[target_id]"]');
    $this->assertNotNull($tags);
    $this->assertStringContainsString('Stub tag', (string) $tags->getValue());
  }

  /**
   * Accept adds the suggested tags to the ones the editor already chose.
   */
  public function testAcceptKeepsTagsAlreadyChosen(): void {
    $kept = Term::create(['vid' => 'apex_tx_tags', 'name' => 'Kept tag']);
    $kept->save();
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai assist',
      'create apex_article content',
      'access content',
    ]));

    $this->drupalGet('node/add/apex_article');
    $page = $this->getSession()->getPage();
    // The Tags field is in a closed group.
    $this->getSession()->executeScript("document.querySelectorAll('details').forEach((group) => { group.open = true; });");
    $chosen = sprintf('Kept tag (%d)', $kept->id());
    $page->fillField('apex_tags[target_id]', $chosen);
    $page->fillField('apex_studio_brief', 'An article about single-origin coffee.');
    $page->find('css', '.apex-builder-studio__generate')->click();
    $accept = $this->assertSession()->waitForElement('css', '.apex-builder-studio__action--accept');
    $this->assertNotNull($accept);
    $accept->click();
    $this->assertSession()->waitForElementRemoved('css', '.apex-builder-studio__preview-item');

    $tags = (string) $page->findField('apex_tags[target_id]')->getValue();
    $this->assertStringContainsString('Stub tag', $tags, 'Control: the suggested tag was added.');
    $this->assertStringContainsString($chosen, $tags, 'The tag chosen before is still there.');
  }

  /**
   * AI Improve changes the field only after Accept.
   */
  public function testImproveWaitsForAccept(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'use apex builder ai assist',
      'create apex_article content',
      'access content',
    ]));

    $this->drupalGet('node/add/apex_article');
    $page = $this->getSession()->getPage();
    $page->fillField('apex_summary[0][value]', 'Written by the editor.');
    $page->find('css', '[name="apex_improve__apex_summary"]')->click();
    $preview = $this->assertSession()->waitForElement('css', '.apex-builder-assist__preview .apex-builder-studio__action--accept');
    $this->assertNotNull($preview);
    $this->assertSame('Written by the editor.', $page->findField('apex_summary[0][value]')->getValue());

    $preview->click();
    $this->assertSame('Stub response.', $page->findField('apex_summary[0][value]')->getValue());
  }

}
