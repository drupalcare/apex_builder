<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the whole apex_builder suite's optional config installs cleanly.
 *
 * Apex_builder ships as config only: node types, view modes, taxonomy
 * vocabularies, and field storages/instances, all in config/optional across
 * the suite parent and 12 content sub-modules. Static scans prove the YAML is
 * well-formed but cannot prove it actually installs — install order,
 * config-dependency resolution, field-type default schema, and strict
 * config-schema validation only fire at runtime.
 *
 * KernelTestBase enables strict config-schema checking. This test enables the
 * full suite plus every module its config depends on, installs the optional
 * config, and asserts the expected config entities materialized. A schema bug
 * (bool-as-int, null-as-sequence, an undeclared field-type default) throws on
 * install; a missing module dependency leaves an expected entity absent and
 * fails an assertion.
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class ApexBuilderOptionalConfigSchemaTest extends KernelTestBase {

  /**
   * The 12 content-type bundles the suite ships.
   */
  private const CONTENT_TYPES = [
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
   * The bundles that carry the shared `apex_sections` field.
   *
   * The landing page always did; nine more types gained it together (owner,
   * 2026-11-29, reversing the 2026-08-16 landing-page-only ruling).
   * SectionsFieldTest pins the per-type detail.
   */
  private const SECTIONS_BUNDLES = [
    'apex_announcement',
    'apex_article',
    'apex_case_study',
    'apex_event',
    'apex_landing_page',
    'apex_location',
    'apex_page',
    'apex_person',
    'apex_resource',
    'apex_service',
  ];

  /**
   * The bundles that must NOT carry `apex_sections` (owner, 2026-11-29).
   *
   * Spelled out rather than derived, because the failure this pins is a field
   * coming back, and a derived list would grow to accommodate it silently.
   */
  private const NO_SECTIONS_BUNDLES = [
    'apex_faq',
    'apex_testimonial',
  ];

  /**
   * All twelve bundles carry the shared `apex_social_image` field.
   *
   * This is its own roster, not derived from SECTIONS_BUNDLES: composing a page
   * implies being shareable, but not composing implies nothing (`apex_faq` and
   * `apex_testimonial` answer on their own URLs). `metatag` fills `og_image`
   * from `[node:apex_social_image:entity:url]`, which needs the field.
   *
   * It is pinned because `SyncExecutor::applySocialImage()` guards with
   * `hasField()` and returns quietly, so a bundle missing the field loses its
   * share card without any error. Its offline twin, which needs no database,
   * is `apex_builder/tests/src/Unit/SocialImageRosterTest.php`.
   */
  private const SOCIAL_IMAGE_BUNDLES = self::CONTENT_TYPES;

  /**
   * How many `card` / `row` / `compact` displays the suite ships.
   *
   * Ten bundles times three modes, plus card/row/compact for `apex_page`
   * (styled in content types v2, decision D15: no Views listing page), a
   * `card` alone for `apex_landing_page`, and the testimonial `quote` mode
   * that case studies embed (D5).
   *
   * The literal sits beside a derived roster on purpose: the roster is globbed
   * off disk, so a deleted file leaves both sides of the comparison; only the
   * count notices.
   */
  private const LISTING_DISPLAY_COUNT = 35;

  /**
   * The taxonomy vocabularies the suite ships.
   */
  private const VOCABULARIES = [
    'apex_tx_category',
    'apex_tx_tags',
    'apex_tx_industry',
    'apex_tx_audience',
  ];

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    // Core infrastructure the shipped config depends on.
    'system',
    'user',
    'field',
    'text',
    'options',
    'datetime',
    'image',
    'file',
    'link',
    'node',
    'taxonomy',
    'entity_reference_revisions',
    'paragraphs',
    // Views backs each content type's listing page (views.view.apex_vl_*).
    'views',
    // APEX suite.
    'apex',
    // apex_builder.info.yml depends on apex:apex_responsive_image (Lead
    // decision A3), and through it on apex_layout and apex_width. A kernel
    // test enables only what it lists, so without these the displays that name
    // the module in `dependencies.module` are dropped, as on a site that never
    // enabled it. A real install enables them first.
    'apex_layout',
    'apex_width',
    'apex_responsive_image',
    'apex_builder',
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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('file');

    // A kernel test does not create a module's `config/install` objects, as a
    // real install does. `image.style.medium` lives there, and every `card`
    // display depends on it, or installOptionalConfig() drops them silently.
    // It is the only dependency of the listing displays that apex_builder does
    // not
    // ship itself; a new one fails the assertion below and names the object.
    $this->installConfig(['image']);

    // Install every enabled module's optional config under strict schema.
    // This is the assertion surface: a schema violation throws here.
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * All 12 content types install as node type config entities.
   */
  public function testContentTypesInstall(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('node_type');
    foreach (self::CONTENT_TYPES as $bundle) {
      $this->assertNotNull(
        $storage->load($bundle),
        sprintf('Node type "%s" was not installed from optional config.', $bundle)
      );
    }
  }

  /**
   * All taxonomy vocabularies install.
   */
  public function testVocabulariesInstall(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('taxonomy_vocabulary');
    foreach (self::VOCABULARIES as $vid) {
      $this->assertNotNull(
        $storage->load($vid),
        sprintf('Vocabulary "%s" was not installed.', $vid)
      );
    }
  }

  /**
   * Three shared view modes install, and the per-type ones are gone.
   *
   * Every content type carries the same three view modes (`card`, `row`,
   * `compact`), so a theme styles `node--card.html.twig` once.
   *
   * Both directions are asserted: a leftover `apex_*` mode is not inert, since
   * a view can still name it and render a layout nobody styles.
   */
  public function testViewModesAndListingsInstall(): void {
    $modes = array_keys(
      $this->container->get('entity_type.manager')
        ->getStorage('entity_view_mode')
        ->loadByProperties(['targetEntityType' => 'node'])
    );
    foreach (['node.card', 'node.row', 'node.compact'] as $mode) {
      $this->assertContains($mode, $modes, sprintf(
        'The shared "%s" view mode installs from apex_builder optional config.',
        $mode,
      ));
    }
    $this->assertSame([], array_values(array_filter(
      $modes,
      static fn (string $id): bool => str_starts_with($id, 'node.apex_'),
    )), 'Per-bundle view modes are retired; the three shared ones replace them.');

    // Each content type's listing view installs.
    $views = $this->container->get('entity_type.manager')->getStorage('view');
    foreach (['apex_vl_article', 'apex_vl_person', 'apex_vl_event', 'apex_vl_testimonial'] as $id) {
      $this->assertNotNull($views->load($id), sprintf('Listing view "%s" installed.', $id));
    }
  }

  /**
   * The paragraphs-backed and link-backed fields install and validate.
   *
   * These are the fields that need a dependency beyond the parent module's:
   * the shared sections field needs paragraphs +
   * entity_reference_revisions, and the location website field needs link.
   * Their presence proves those dependencies resolved and their config
   * validated under strict schema.
   *
   * Sections is asserted on SECTIONS_BUNDLES and forbidden on the rest: the
   * negative half catches the field coming back, the positive half proves the
   * paragraphs + entity_reference_revisions dependencies resolve.
   */
  public function testDependencyBackedFieldsInstall(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('field_config');

    foreach (self::SECTIONS_BUNDLES as $bundle) {
      $this->assertNotNull(
        $storage->load('node.' . $bundle . '.apex_sections'),
        sprintf('The sections field did not install on %s.', $bundle)
      );
    }
    foreach (self::NO_SECTIONS_BUNDLES as $bundle) {
      $this->assertNull(
        $storage->load('node.' . $bundle . '.apex_sections'),
        sprintf(
          '%s must not carry sections yet: the owner is adding the field one '
          . 'batch of types at a time (2026-11-29). Move the bundle from '
          . 'NO_SECTIONS_BUNDLES to SECTIONS_BUNDLES here and into '
          . 'SectionsFieldTest::sectionsBundles() when its batch lands, and '
          . 'change SiteContentTypeTest in apex_author, which pins the same '
          . 'fact from the other side.',
          $bundle
        )
      );
    }
    $this->assertNotNull(
      $storage->load('node.apex_location.apex_location_website'),
      'The link website field did not install.'
    );
  }

  /**
   * Every bundle can carry its own share picture.
   *
   * All twelve, no exclusions, so there is no negative half to assert.
   */
  public function testTheShareCardFieldInstallsOnEveryPageLikeBundle(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('field_config');

    // The roster must stay every content type, or the loop below silently
    // stops covering something.
    $this->assertSame(
      self::CONTENT_TYPES,
      self::SOCIAL_IMAGE_BUNDLES,
      'The share-card roster is no longer every content type. It was derived '
      . 'from the sections roster once, and followed that roster from ten '
      . 'bundles down to one when a ruling about paragraphs changed — pinning '
      . 'nine bundles out of this test without failing it.'
    );

    foreach (self::SOCIAL_IMAGE_BUNDLES as $bundle) {
      $this->assertNotNull(
        $storage->load('node.' . $bundle . '.apex_social_image'),
        sprintf(
          'The share-card field did not install on %s. Every page of that '
          . 'type will render no og:image, the sync will report success, and '
          . 'nothing else will mention it.',
          $bundle
        )
      );
    }
  }

  /**
   * Every shipped listing display survives a real optional-config install.
   *
   * `ConfigInstaller::installOptionalConfig()` silently unsets any object whose
   * dependencies are unmet
   * (`core/lib/Drupal/Core/Config/ConfigInstaller.php:281-295`),
   * e.g. a display depending on `field.field.node.<bundle>.title`, which does
   * not exist because `title`, `created` and `uid` are core base fields. Sites
   * that installed the displays directly (`install-view-modes.php`) bypass
   * that route, so this test is the only place the user's route runs.
   *
   * The roster is derived from the shipped files; the count is pinned beside
   * it, since a deleted file disappears from both sides of a derived
   * comparison.
   */
  public function testEveryShippedListingDisplayInstalls(): void {
    $shipped = $this->shippedListingDisplayIds();

    // Control: an empty glob and an empty tree give the same output.
    $this->assertContains(
      'node.apex_article.card',
      $shipped,
      'The glob over config/optional found no apex_article card display, so '
      . 'it is aimed wrong and every conclusion below it is worthless.'
    );
    $this->assertCount(
      self::LISTING_DISPLAY_COUNT,
      $shipped,
      sprintf(
        'The suite ships %d listing displays: ten bundles times three modes, '
        . 'plus card/row/compact for apex_page (no Views listing, D15), a '
        . '`card` alone for apex_landing_page and the testimonial quote mode '
        . '(D5). Found %d. If a display '
        . 'was added or retired on purpose, change the number here in the '
        . 'same commit -- a derived roster hides a deleted file from itself.',
        self::LISTING_DISPLAY_COUNT,
        count($shipped),
      )
    );

    $storage = $this->container->get('entity_type.manager')
      ->getStorage('entity_view_display');
    $missing = [];
    foreach ($shipped as $id) {
      if ($storage->load($id) === NULL) {
        $missing[] = $id;
      }
    }

    $this->assertSame([], $missing, sprintf(
      'installOptionalConfig() dropped %d of %d shipped listing displays and '
      . 'said nothing (ConfigInstaller.php:281-295 unsets, it does not '
      . 'throw). A fresh install renders `default` -- the whole node -- '
      . 'wherever these are missing, and reports success. Read the dropped '
      . "objects' dependencies.config: the usual cause is a name that no "
      . 'module ships, and the usual culprit is a base field (`title`, '
      . "`created`, `uid`) given a `field.field.*` dependency it cannot have. "
      . 'Dropped: %s',
      count($missing),
      count($shipped),
      implode(', ', $missing),
    ));
  }

  /**
   * Reads the listing-display IDs the suite actually ships, off disk.
   *
   * @return list<string>
   *   Config-entity IDs in `node.<bundle>.<mode>` form, sorted, for every
   *   shipped `card`, `row` or `compact` display. `default` is excluded: core
   *   creates one for every bundle whether we ship a file or not, so its
   *   presence would prove nothing about the optional-config route.
   */
  private function shippedListingDisplayIds(): array {
    $root = \Drupal::service('extension.list.module')->getPath('apex_builder');
    $pattern = $root
      . '/modules/*/config/optional/core.entity_view_display.node.*.yml';

    $ids = [];
    foreach (glob($pattern) ?: [] as $path) {
      // The file name embeds the entity ID: `node.apex_article.card`.
      $id = substr(basename($path, '.yml'), strlen('core.entity_view_display.'));
      if (!str_ends_with($id, '.default')) {
        $ids[] = $id;
      }
    }
    sort($ids);

    return $ids;
  }

}
