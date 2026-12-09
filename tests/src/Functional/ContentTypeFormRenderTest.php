<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Renders every APEX Builder content type's add form over real HTTP.
 *
 * Each content type ships its fields, field groups, and widgets as optional
 * config (the form display), which installs all-or-nothing on its
 * dependencies. This test enables all twelve types together and confirms each
 * "node/add" form actually builds and renders with its configured apex_* field
 * widgets — proving the form displays installed (not the empty fallback) and,
 * because every cross-type target is present here, that the runtime cross-type
 * widget attach (the Option B decouple) puts those fields back on the form.
 *
 * Needs the test HTTP server (like the FunctionalJavascript tests) but no
 * browser; it is grouped 'apex_builder_functional' so a unit/kernel CI run can
 * exclude it.
 */
#[Group('apex_builder')]
#[Group('apex_builder_functional')]
#[RunTestsInSeparateProcesses]
final class ContentTypeFormRenderTest extends BrowserTestBase {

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
    'apex_builder_page',
    'apex_builder_landing_page',
    'apex_builder_event',
    'apex_builder_person',
    'apex_builder_case_study',
    'apex_builder_faq',
    'apex_builder_resource',
    'apex_builder_service',
    'apex_builder_location',
    'apex_builder_announcement',
    'apex_builder_testimonial',
  ];

  /**
   * The twelve content type machine names, in the order above.
   *
   * @var list<string>
   */
  private const TYPES = [
    'apex_article',
    'apex_page',
    'apex_landing_page',
    'apex_event',
    'apex_person',
    'apex_case_study',
    'apex_faq',
    'apex_resource',
    'apex_service',
    'apex_location',
    'apex_announcement',
    'apex_testimonial',
  ];

  /**
   * Every content type's add form renders with its configured fields.
   */
  public function testEveryContentTypeAddFormRenders(): void {
    $permissions = ['access content'];
    foreach (self::TYPES as $type) {
      $permissions[] = 'create ' . $type . ' content';
    }
    $this->drupalLogin($this->drupalCreateUser($permissions));

    $assert = $this->assertSession();
    foreach (self::TYPES as $type) {
      $this->drupalGet('node/add/' . $type);
      $assert->statusCodeEquals(200);
      // At least one configured apex_* field widget renders, proving the
      // optional form display installed rather than falling back to an empty
      // default with no field widgets.
      $assert->elementExists('css', "[name^='apex_']");
    }
  }

  /**
   * A cross-type reference field renders when its target module is installed.
   *
   * Guards the Option B decouple end-to-end: apex_author is not stored in the
   * article form display, but apex_builder_person is enabled here, so the
   * runtime hook must attach the author widget to the rendered form.
   */
  public function testDecoupledReferenceFieldRendersWhenTargetInstalled(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'create apex_article content',
    ]));

    $this->drupalGet('node/add/apex_article');
    $this->assertSession()->fieldExists('apex_author[0][target_id]');
  }

}
