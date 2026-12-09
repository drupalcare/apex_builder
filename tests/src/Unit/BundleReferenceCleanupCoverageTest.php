<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Guards the BundleReferenceCleanup coverage invariant.
 *
 * \Drupal\apex_builder\Helper\BundleReferenceCleanup removes references to a
 * node bundle from cross-bundle entity_reference fields during a sub-module's
 * hook_uninstall(), so a partial uninstall never leaves orphaned, broken
 * fields. That only works if every node bundle that is the explicit target of
 * a cross-bundle reference also owns a removeReferencesTo() cleanup call.
 *
 * This is a source-of-truth drift test: the field configs are the truth, the
 * cleanup calls derive from them. When a future field adds an explicit
 * target_bundles reference to a node bundle whose sub-module has no cleanup
 * call, this test fails instead of shipping a latent orphaned-field bug.
 *
 * The test is filesystem-only (no Drupal bootstrap): it parses the shipped
 * config YAML and greps the .install files, so it runs in a plain unit suite.
 */
#[Group('apex_builder')]
#[CoversNothing]
final class BundleReferenceCleanupCoverageTest extends TestCase {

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
   * Every explicitly referenced node bundle must have an uninstall cleanup.
   */
  public function testEveryReferencedNodeBundleHasCleanupCall(): void {
    $referenced = $this->referencedNodeBundles();
    $cleaned = $this->cleanedBundles();

    // Guard against a path/glob mistake silently passing the test: the suite
    // ships known cross-bundle references, so this set is never empty.
    $this->assertNotEmpty(
      $referenced,
      'No cross-bundle node references found — the config glob is likely '
      . 'wrong (expected the shipped default:node target_bundles fields).'
    );

    $missing = array_values(array_diff($referenced, $cleaned));
    sort($missing);

    $this->assertSame([], $missing, sprintf(
      'Node bundle(s) [%s] are the explicit target of a cross-bundle '
      . 'entity_reference field but have no '
      . 'BundleReferenceCleanup::removeReferencesTo() call in their '
      . "sub-module's hook_uninstall(). Add the cleanup call so a partial "
      . 'uninstall does not leave orphaned, broken fields.',
      implode(', ', $missing)
    ));
  }

  /**
   * Collects node bundles that cross-bundle entity_reference fields target.
   *
   * Only fields with an explicit, non-empty handler_settings.target_bundles
   * create a per-bundle config dependency that a partial uninstall could
   * orphan. A null target_bundles ("all bundles") carries no such dependency
   * and is intentionally excluded, mirroring the helper's own skip logic.
   *
   * @return list<string>
   *   The referenced node bundle machine names, unique and unordered.
   */
  private function referencedNodeBundles(): array {
    $pattern = $this->moduleRoot
      . '/modules/apex_builder_*/config/optional/field.field.node.*.yml';
    $bundles = [];

    foreach (glob($pattern) ?: [] as $file) {
      $config = Yaml::parseFile($file);
      $settings = $config['settings'] ?? [];
      if (($settings['handler'] ?? '') !== 'default:node') {
        continue;
      }
      $targets = $settings['handler_settings']['target_bundles'] ?? NULL;
      if (!is_array($targets) || $targets === []) {
        continue;
      }
      foreach (array_keys($targets) as $bundle) {
        $bundles[(string) $bundle] = TRUE;
      }
    }

    return array_keys($bundles);
  }

  /**
   * Collects node bundles that a sub-module hook_uninstall() cleans up.
   *
   * @return list<string>
   *   The cleaned node bundle machine names, unique and unordered.
   */
  private function cleanedBundles(): array {
    $pattern = $this->moduleRoot . '/modules/apex_builder_*/*.install';
    $bundles = [];

    foreach (glob($pattern) ?: [] as $file) {
      $source = (string) file_get_contents($file);
      $matched = preg_match_all(
        "/removeReferencesTo\\(\\s*'node'\\s*,\\s*'([^']+)'\\s*\\)/",
        $source,
        $matches
      );
      if ($matched === FALSE) {
        continue;
      }
      foreach ($matches[1] as $bundle) {
        $bundles[$bundle] = TRUE;
      }
    }

    return array_keys($bundles);
  }

}
