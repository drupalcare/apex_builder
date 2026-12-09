<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every README's stated core floor equals its own module's info.yml.
 *
 * `core_version_requirement` is what Drupal enforces at install, so a README
 * stating a lower floor misleads a site that then watches the install refuse.
 * The `.info.yml` is the owner; the README's copy cannot be derived away, so
 * it is pinned.
 *
 * apex_builder is a separate drupal.org project, so the sibling
 * `Drupal\Tests\apex\Unit\ReadmeCoreVersionDriftTest` does not reach these
 * files.
 *
 * The minimum counts are the control: "every claim matches" is satisfied by a
 * scan that finds no claims at all.
 *
 * The sibling's `NOT_A_SUPPORT_FLOOR` allowlist (for statements like "OOP
 * hooks (Drupal 11.1+)") is not needed, as no apex_builder README has such a
 * sentence; if one is added, port the allowlist rather than loosening the
 * pattern.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
final class ReadmeCoreVersionDriftTest extends TestCase {

  /**
   * Every README states a Drupal floor, and it matches its own manifest.
   */
  public function testEveryReadmeStatesItsOwnModulesCoreFloor(): void {
    $readmes = $this->readmes();

    $this->assertGreaterThanOrEqual(13, count($readmes), sprintf(
      'Found %d README.md files, expected at least 13 (the parent plus the 12 '
      . 'content-type sub-modules). Fewer means this scan has stopped finding '
      . 'them, not that the project stopped shipping them -- and every '
      . 'assertion below would then pass on a short list.',
      count($readmes),
    ));

    $problems = [];
    $checked = 0;

    foreach ($readmes as $readme) {
      $manifest = $this->manifestFor($readme);
      if ($manifest === NULL) {
        $problems[] = $this->shortPath($readme)
          . ': no .info.yml beside or above it, so nothing owns its claim';
        continue;
      }

      $declared = $this->declaredFloor($manifest);
      $stated = $this->statedFloor($readme);

      if ($declared === NULL) {
        $problems[] = $this->shortPath($manifest)
          . ': declares no core_version_requirement';
        continue;
      }
      if ($stated === NULL) {
        $problems[] = $this->shortPath($readme)
          . ': states no Drupal version. It is the first thing a reader checks '
          . 'and the one thing that decides whether the install succeeds';
        continue;
      }

      $checked++;
      if ($stated !== $declared) {
        $problems[] = sprintf(
          '%s says Drupal %s+ while %s declares %s',
          $this->shortPath($readme),
          $stated,
          basename($manifest),
          $declared,
        );
      }
    }

    $this->assertGreaterThanOrEqual(13, $checked, sprintf(
      'Compared %d README/manifest pairs, expected at least 13. Fewer means '
      . 'the pairs stopped being read, not that they stopped disagreeing.',
      $checked,
    ));

    $this->assertSame([], $problems, sprintf(
      "These READMEs disagree with the manifest Drupal actually reads:\n  %s\n\n"
      . 'The .info.yml is the owner -- it is the copy that decides whether the '
      . 'install succeeds. Correct the README, never the manifest, unless the '
      . 'floor genuinely moved.',
      implode("\n  ", $problems),
    ));
  }

  /**
   * The first hard dependency this manifest takes on a non-project module.
   *
   * "Project" means core (an unprefixed name), `apex:*` and `apex_builder:*`
   * -- everything this maintainer ships and whose floor therefore moves with
   * the suite. Anything else is third-party contrib, whose own
   * `core_version_requirement` caps what the dependent module may honestly
   * advertise.
   *
   * @param string $manifest
   *   Absolute path to an .info.yml.
   *
   * @return string|null
   *   The dependency string, or NULL when every dependency is in-project.
   */
  private function contribGatedDependency(string $manifest): ?string {
    $parsed = Yaml::parseFile($manifest);
    $dependencies = is_array($parsed) ? ($parsed['dependencies'] ?? []) : [];

    if (!is_array($dependencies)) {
      return NULL;
    }

    foreach ($dependencies as $dependency) {
      if (!is_string($dependency) || !str_contains($dependency, ':')) {
        // No colon means core, which never gates the floor downward.
        continue;
      }
      [$project] = explode(':', $dependency, 2);
      if ($project !== 'apex' && $project !== 'apex_builder'
        && $project !== 'drupal') {
        return $dependency;
      }
    }

    return NULL;
  }

  /**
   * Every manifest in the project declares the same floor.
   *
   * A separate assertion, because the one above compares each README with its
   * own manifest and cannot see manifests drifting apart from each other.
   */
  public function testEveryManifestDeclaresTheSameFloor(): void {
    $byFloor = [];
    $gated = [];
    foreach ($this->manifests() as $manifest) {
      $floor = $this->declaredRequirement($manifest);
      if ($floor === NULL) {
        continue;
      }
      if ($this->contribGatedDependency($manifest) !== NULL) {
        $gated[$this->shortPath($manifest)] = $floor;
        continue;
      }
      $byFloor[$floor][] = $this->shortPath($manifest);
    }

    // A module whose hard dependency is a contrib project cannot advertise a
    // core version that dependency does not support.
    // `apex_builder_ai_bridge` requires `ai:ai` (`^10.5 || ^11.2`), so it
    // declares `^11.3`. The exemption may only say something the project's
    // floor already contains: it can drop `|| ^12`, never reach below the
    // floor.
    $common = array_key_first($byFloor);
    foreach ($gated as $file => $floor) {
      $this->assertStringStartsWith($floor, (string) $common, sprintf(
        '%s declares `%s`, which is not a narrowing of the project floor '
        . '`%s`. A contrib-gated module may drop a core version its '
        . 'dependency cannot run on; it may not admit one the rest of the '
        . 'project rejects, and it may not move the floor down.',
        $file,
        $floor,
        (string) $common,
      ));
    }

    $this->assertGreaterThanOrEqual(
      16,
      array_sum(array_map('count', $byFloor)) + count($gated),
      'Fewer than 16 manifests declared a core_version_requirement. The '
      . 'scan has stopped finding them.',
    );

    $this->assertCount(1, $byFloor, sprintf(
      "The project declares more than one core floor:\n%s",
      implode("\n", array_map(
        static fn (string $floor, array $files): string
          => '  ' . $floor . ' -- ' . implode(', ', $files),
        array_keys($byFloor),
        $byFloor,
      )),
    ));
  }

  /**
   * Every README.md in the project.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function readmes(): array {
    $root = $this->projectRoot();
    $found = array_merge(
      glob($root . '/README.md') ?: [],
      glob($root . '/modules/*/README.md') ?: [],
    );
    sort($found);

    return $found;
  }

  /**
   * Every *.info.yml in the project, excluding test fixtures.
   *
   * A fixture module under `tests/` is not shipped and has no README, so
   * holding it to the project's floor would be pinning the wrong thing.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function manifests(): array {
    $root = $this->projectRoot();
    $found = array_merge(
      glob($root . '/*.info.yml') ?: [],
      glob($root . '/modules/*/*.info.yml') ?: [],
    );
    sort($found);

    return $found;
  }

  /**
   * The manifest that owns a README.
   *
   * @param string $readme
   *   Absolute path to a README.md.
   *
   * @return string|null
   *   Absolute path to the .info.yml beside it, or NULL.
   */
  private function manifestFor(string $readme): ?string {
    $found = glob(dirname($readme) . '/*.info.yml') ?: [];

    return $found === [] ? NULL : $found[0];
  }

  /**
   * The raw core_version_requirement string from a manifest.
   *
   * @param string $manifest
   *   Absolute path to an .info.yml.
   *
   * @return string|null
   *   The constraint, or NULL when the manifest declares none.
   */
  private function declaredRequirement(string $manifest): ?string {
    $data = Yaml::parseFile($manifest);
    if (!is_array($data)) {
      return NULL;
    }
    $value = $data['core_version_requirement'] ?? NULL;

    return is_string($value) ? trim($value) : NULL;
  }

  /**
   * The numeric floor a manifest declares, e.g. `11.3`.
   *
   * Takes the FIRST constraint in the string, which is the lowest core release
   * that will install the module. `^11.3 || ^12` floors at 11.3; the `^12` arm
   * says the module is forward-compatible, not that it needs 12.
   *
   * @param string $manifest
   *   Absolute path to an .info.yml.
   *
   * @return string|null
   *   A `major.minor` string, or NULL.
   */
  private function declaredFloor(string $manifest): ?string {
    $requirement = $this->declaredRequirement($manifest);
    if ($requirement === NULL) {
      return NULL;
    }

    return preg_match('/(\d+\.\d+)/', $requirement, $m) === 1 ? $m[1] : NULL;
  }

  /**
   * The Drupal floor a README states, e.g. `11.3`.
   *
   * Matches the project's one house form, `- Drupal 11.3+, PHP 8.3+`, and the
   * parent's `- Drupal 11.3+ (forward-compatible...)` variant. Both are a
   * bullet in `## Requirements` naming the floor with a trailing `+`.
   *
   * @param string $readme
   *   Absolute path to a README.md.
   *
   * @return string|null
   *   A `major.minor` string, or NULL when the README states no floor.
   */
  private function statedFloor(string $readme): ?string {
    $text = (string) file_get_contents($readme);

    return preg_match('/^-\s+Drupal\s+(\d+\.\d+)\+/m', $text, $m) === 1
      ? $m[1]
      : NULL;
  }

  /**
   * The apex_builder project root.
   *
   * @return string
   *   Absolute path.
   */
  private function projectRoot(): string {
    // tests/src/Unit -> tests/src -> tests -> project root.
    return dirname(__DIR__, 3);
  }

  /**
   * A path relative to the project root, for readable failure messages.
   *
   * @param string $path
   *   An absolute path inside the project.
   *
   * @return string
   *   The relative path.
   */
  private function shortPath(string $path): string {
    $root = $this->projectRoot() . '/';

    return str_starts_with($path, $root)
      ? substr($path, strlen($root))
      : $path;
  }

}
