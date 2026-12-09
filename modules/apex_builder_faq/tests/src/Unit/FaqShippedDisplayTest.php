<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_faq\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The shipped FAQ displays print the question once and trim listing answers (v2).
 *
 * The node title already carries the question, so a display showing
 * `apex_faq_question` prints it twice, and an untrimmed `apex_faq_answer`
 * makes a card as long as the whole answer. The shipped `config/optional`
 * files are the only copy of these facts, so the trim length is not restated
 * here; only its shape is pinned.
 *
 * It does not prove the rendering is right; the Functional tier does.
 */
#[Group('apex_builder_faq')]
final class FaqShippedDisplayTest extends TestCase {

  /**
   * Every shipped apex_faq view display.
   */
  private const MODES = ['default', 'card', 'row', 'compact'];

  /**
   * The listing modes, where a full answer would swamp the card.
   */
  private const LISTING_MODES = ['card', 'row'];

  /**
   * The full page shows the question, every listing hides it.
   *
   * The template prints the question strip only when it differs from the title;
   * a listing shows the title, so a visible question would print it twice.
   */
  public function testOnlyTheFullPageShowsTheQuestion(): void {
    $visible = [];
    foreach (self::MODES as $mode) {
      if (isset($this->shippedDisplay($mode)['content']['apex_faq_question'])) {
        $visible[] = $mode;
      }
    }

    $this->assertSame(['default'], $visible);
  }

  /**
   * The full page shows the picture and the share bar (rail, D7).
   */
  public function testTheFullPageShowsPictureAndShare(): void {
    $content = $this->shippedDisplay('default')['content'];

    $this->assertSame('apex_responsive_image', $content['apex_featured_image']['type']);
    $this->assertSame('apex_card', $content['apex_featured_image']['settings']['apex_responsive_image_mode']);
    $this->assertArrayHasKey('apex_share', $content);
  }

  /**
   * The listing modes trim the answer.
   *
   * Separate from the assertion above: a visible question is a duplicated
   * field, an untrimmed answer a card as long as the article.
   */
  public function testTheListingModesTrimTheAnswer(): void {
    foreach (self::LISTING_MODES as $mode) {
      $answer = $this->shippedDisplay($mode)['content']['apex_faq_answer']
        ?? NULL;

      $this->assertIsArray($answer, sprintf(
        'The `%s` display does not show apex_faq_answer at all.',
        $mode,
      ));
      $this->assertSame('text_trimmed', $answer['type'] ?? NULL, sprintf(
        'The `%s` display formats the answer as `%s`; a listing needs '
        . '`text_trimmed` or it renders the full answer.',
        $mode,
        $answer['type'] ?? '(none)',
      ));

      $length = $answer['settings']['trim_length'] ?? NULL;
      $this->assertIsInt($length, sprintf(
        'The `%s` display trims to %s, which is not a length.',
        $mode,
        var_export($length, TRUE),
      ));
      $this->assertGreaterThan(0, $length);
    }
  }

  /**
   * Words only: no listing mode shows a picture (FAMILY F9).
   *
   * A picture also adds a second link to a card (F8).
   */
  public function testNoListingModeShowsThePicture(): void {
    foreach (['card', 'row', 'compact'] as $mode) {
      $this->assertArrayNotHasKey(
        'apex_featured_image',
        $this->shippedDisplay($mode)['content'],
        sprintf('The `%s` display shows the picture; an FAQ listing is words only.', $mode),
      );
    }
  }

  /**
   * The compact display lists the question, never the answer (FAMILY F14).
   */
  public function testCompactDoesNotRenderTheAnswer(): void {
    $this->assertArrayNotHasKey(
      'apex_faq_answer',
      $this->shippedDisplay('compact')['content'],
      'The compact display renders the full answer; it is a short title and a tag.',
    );
  }

  /**
   * The full page prints the question in the page title only (FAMILY F4).
   */
  public function testTheFullPageHidesTheTitle(): void {
    $this->assertArrayNotHasKey('title', $this->shippedDisplay('default')['content']);
  }

  /**
   * The accordion index is its own view and installs only with vvja.
   *
   * Core skips optional config whose module dependency is missing, so the
   * listing view `apex_vl_faq` stays installable without vvja.
   */
  public function testTheAccordionIndexNeedsVvjaAndTheListingViewDoesNot(): void {
    $dir = dirname(__DIR__, 3) . '/config/optional/';
    $index = Yaml::parseFile($dir . 'views.view.apex_vl_faq_index.yml');
    $listing = Yaml::parseFile($dir . 'views.view.apex_vl_faq.yml');

    $this->assertContains('vvja', $index['dependencies']['module']);
    $this->assertNotContains('vvja', $listing['dependencies']['module']);
    $this->assertSame(
      'views_vvja',
      $index['display']['default']['display_options']['style']['type'],
    );
    $this->assertSame(
      ['title', 'apex_faq_answer', 'view_node'],
      array_keys($index['display']['default']['display_options']['fields']),
    );
    $this->assertSame('page', $index['display']['page_index']['display_plugin']);
    $this->assertSame('block', $index['display']['block_more']['display_plugin']);
    $this->assertTrue($index['display']['block_more']['display_options']['arguments']['nid']['not']);
    $this->assertSame(
      'apex-faqs/all-questions',
      $index['display']['page_index']['display_options']['path'],
    );
  }

  /**
   * The accordion's inline icons are the shipped Material files.
   *
   * The view keeps a copy of each icon's markup (vvja takes markup, not a file
   * name); the files in the parent's icons/material are the one source, so a
   * path that differs is drift.
   */
  public function testTheAccordionIconsAreTheShippedMaterialFiles(): void {
    $dir = dirname(__DIR__, 3) . '/config/optional/';
    $options = Yaml::parseFile($dir . 'views.view.apex_vl_faq_index.yml')['display']['default']['display_options']['style']['options'];
    $icons = dirname(__DIR__, 5) . '/icons/material/';
    $map = [
      'svg_expand_content' => 'expand_more',
      'svg_collapse_content' => 'expand_more',
      'svg_expand_all' => 'unfold_more',
      'svg_collapse_all' => 'unfold_less',
    ];
    foreach ($map as $option => $name) {
      $this->assertSame(1, preg_match('/<path d="([^"]+)"/', (string) file_get_contents($icons . $name . '.svg'), $file));
      $this->assertSame(1, preg_match('/<path d="([^"]+)"/', (string) $options[$option], $view), $option);
      $this->assertSame($file[1], $view[1], sprintf('%s differs from icons/material/%s.svg', $option, $name));
    }
    $this->assertTrue($options['enable_deeplink']);
  }

  /**
   * The picture is optional: the field is not required (FAMILY F9).
   */
  public function testTheFeaturedImageIsNotRequired(): void {
    $field = Yaml::parseFile(
      dirname(__DIR__, 3) . '/config/optional/field.field.node.apex_faq.apex_featured_image.yml',
    );

    $this->assertFalse($field['required']);
  }

  /**
   * One shipped view display, parsed.
   *
   * @param string $mode
   *   The view mode machine name.
   *
   * @return array<string, mixed>
   *   The parsed YAML.
   */
  private function shippedDisplay(string $mode): array {
    $path = dirname(__DIR__, 3) . '/config/optional/'
      . 'core.entity_view_display.node.apex_faq.' . $mode . '.yml';

    $this->assertFileExists($path, sprintf(
      'The `%s` view display is not shipped.',
      $mode,
    ));

    $data = Yaml::parseFile($path);
    $this->assertIsArray($data);

    return $data;
  }

}
