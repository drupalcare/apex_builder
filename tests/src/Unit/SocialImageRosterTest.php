<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins that EVERY bundle can carry a share picture, with no exceptions.
 *
 * THE RULE, one sentence: every content type this module ships gets
 * `apex_social_image`, because every one of them has a URL, and a URL gets
 * pasted into Slack.
 *
 * `metatag.metatag_defaults.node` sets `og_image` from
 * `[node:apex_social_image:entity:url]` and `og_image_alt` from
 * `[node:title]`. The image token needs a field, the alt token only a title,
 * so a bundle without the field emits `og:image:alt` and `twitter:image:alt`
 * with no image beside them.
 *
 * A roster test rather than a page check: a check fetching only a front page
 * and one interior page (both `landing_page` or `page`) never runs on the
 * failing bundle. This asks at the layer that decides it, the shipped field
 * config.
 *
 * There is deliberately no exception list, unlike its sibling
 * `CategoryRosterTest`: a record composes nothing but is still reachable, so
 * the argument that excuses it from `apex_category` does not reach this
 * field.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class SocialImageRosterTest extends TestCase {

  /**
   * Absolute path to the apex_builder module root.
   *
   * @var string
   */
  private string $moduleRoot;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // tests/src/Unit -> tests/src -> tests -> module root.
    $this->moduleRoot = dirname(__DIR__, 3);
  }

  /**
   * Every bundle this module ships carries apex_social_image.
   */
  public function testEveryBundleCanCarryOneShareImage(): void {
    $bundles = $this->bundles();
    $this->assertNotSame([], $bundles,
      'No node.type file was found under ' . $this->moduleRoot
      . '/modules. The glob has stopped matching and this test was about to '
      . 'pass on an empty list.');

    $missing = array_values(array_filter(
      $bundles,
      fn (string $bundle): bool => !$this->hasInstance($bundle),
    ));

    $this->assertSame([], $missing, sprintf(
      "These bundles ship no apex_social_image, so every page of them emits\n"
      . "og:image:alt and twitter:image:alt with no image beside them:\n  %s\n"
      . 'Add field.field.node.<bundle>.apex_social_image.yml to the bundle '
      . 'module. Pre-release, sites install from scratch, so no post-update '
      . 'goes with it.',
      implode("\n  ", $missing),
    ));
  }

  /**
   * The storage every instance points at is single-valued and an image.
   *
   * A share card shows one picture. Cardinality is the only thing stopping a
   * second value being stored where nothing would ever render it.
   */
  public function testTheStorageIsOneImage(): void {
    $storage = Yaml::parseFile($this->moduleRoot
      . '/config/optional/field.storage.node.apex_social_image.yml');

    $this->assertSame('image', $storage['type'] ?? NULL,
      'The apex_social_image storage is not an image field.');
    $this->assertSame(1, $storage['cardinality'] ?? NULL,
      'The apex_social_image storage is not single-valued. og:image is one '
      . 'URL, so a second value could only ever be stored and ignored.');
  }

  /**
   * Every instance is optional and offers alt text.
   *
   * Optional on purpose: `SyncExecutor::applySocialImage()` writes the site's
   * default onto any page naming no picture, so a required field would block
   * UI saves for a value the files supply. Alt is available but not required,
   * since the metatag default fills `og:image:alt` from the node title.
   */
  public function testEveryInstanceIsOptionalAndCanCarryAlt(): void {
    foreach ($this->instancePaths() as $path) {
      $name = basename($path, '.yml');
      $data = Yaml::parseFile($path);

      $this->assertFalse($data['required'] ?? TRUE, sprintf(
        '%s is required. The site default supplies this picture on sync, so a '
        . 'required field only blocks an editor saving in the UI.',
        $name,
      ));
      $this->assertTrue($data['settings']['alt_field'] ?? FALSE, sprintf(
        '%s has no alt field. An image field with no alt is one an editor '
        . 'cannot describe.',
        $name,
      ));
    }
  }

  /**
   * The field is on every default form display and on no default view display.
   *
   * Off the form display an editor cannot set the picture; on the view
   * display it renders a second time inside the page body (`hidden` is where
   * the original bundles put it).
   */
  public function testItIsEditableAndNeverRenderedInThePage(): void {
    $problems = [];
    foreach ($this->bundles() as $bundle) {
      if (!$this->hasInstance($bundle)) {
        continue;
      }

      $form = $this->display('entity_form_display', $bundle);
      if (!isset($form['content']['apex_social_image'])) {
        $problems[] = $bundle . ': no widget on the default form display';
      }

      $view = $this->display('entity_view_display', $bundle);
      if (isset($view['content']['apex_social_image'])) {
        $problems[] = $bundle . ': rendered in the page body';
      }
      elseif (($view['hidden']['apex_social_image'] ?? FALSE) !== TRUE) {
        $problems[] = $bundle . ': not listed under hidden on the view display';
      }
    }

    $this->assertSame([], $problems, sprintf(
      "apex_social_image is misplaced on these displays:\n  %s",
      implode("\n  ", $problems),
    ));
  }

  /**
   * Every bundle the module ships, read from its node.type file.
   *
   * @return list<string>
   *   The bundle machine names, sorted.
   */
  private function bundles(): array {
    $bundles = [];
    $pattern = $this->moduleRoot . '/modules/*/config/optional/node.type.*.yml';
    foreach (glob($pattern) ?: [] as $path) {
      $bundles[] = substr(basename($path, '.yml'), strlen('node.type.'));
    }
    sort($bundles);

    return $bundles;
  }

  /**
   * Every shipped apex_social_image instance file.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function instancePaths(): array {
    $paths = glob($this->moduleRoot
      . '/modules/*/config/optional/field.field.node.*.apex_social_image.yml')
      ?: [];
    $this->assertNotSame([], $paths,
      'No apex_social_image instance file was found, which contradicts the '
      . 'module shipping the field.');

    return array_values($paths);
  }

  /**
   * Whether a bundle ships an apex_social_image field instance.
   *
   * @param string $bundle
   *   The bundle machine name.
   *
   * @return bool
   *   TRUE when an instance file exists for the bundle.
   */
  private function hasInstance(string $bundle): bool {
    $pattern = $this->moduleRoot . '/modules/*/config/optional/field.field.node.'
      . $bundle . '.apex_social_image.yml';

    return glob($pattern) !== [];
  }

  /**
   * One bundle's shipped default display, decoded.
   *
   * @param string $kind
   *   Either `entity_form_display` or `entity_view_display`.
   * @param string $bundle
   *   The bundle machine name.
   *
   * @return array<string, mixed>
   *   The decoded config, or an empty array when the module ships none.
   */
  private function display(string $kind, string $bundle): array {
    $paths = glob($this->moduleRoot . '/modules/*/config/optional/core.'
      . $kind . '.node.' . $bundle . '.default.yml') ?: [];

    return $paths === [] ? [] : Yaml::parseFile($paths[0]);
  }

}
