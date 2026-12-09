<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Availability;

use Drupal\apex_builder_compose\Model\ModuleAvailability;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Component\Serialization\Yaml;

/**
 * Discovers paragraph-bundle modules and checks the curated VVJ patterns.
 */
final class AvailabilityProvider implements AvailabilityProviderInterface {

  /**
   * The info.yml package every paragraph-bundle sub-module declares.
   */
  private const PB_PACKAGE = 'Paragraphs Bundles';

  /**
   * The suite framework module — shares the package but ships no bundle.
   */
  private const PB_FRAMEWORK = 'paragraphs_bundles';

  /**
   * The parsed VVJ pattern registry; NULL until first read.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $patterns = NULL;

  /**
   * Constructs an AvailabilityProvider.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Lists every module on disk, enabled or not, with its info.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Reports whether a module is enabled.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Resolves the module path to locate the VVJ pattern file.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ExtensionPathResolver $pathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function paragraphBundleModules(): array {
    $modules = [];
    foreach ($this->moduleList->getList() as $name => $extension) {
      if (($extension->info['package'] ?? '') !== self::PB_PACKAGE) {
        continue;
      }
      if ((string) $name === self::PB_FRAMEWORK) {
        continue;
      }
      $modules[] = new ModuleAvailability(
        (string) $name,
        isset($extension->info['name']) ? (string) $extension->info['name'] : (string) $name,
        isset($extension->info['description']) ? (string) $extension->info['description'] : '',
        $this->moduleHandler->moduleExists((string) $name),
      );
    }

    usort($modules, static fn (ModuleAvailability $a, ModuleAvailability $b): int => strcasecmp($a->label, $b->label));

    return $modules;
  }

  /**
   * {@inheritdoc}
   */
  public function vvjPatterns(): array {
    $patterns = [];
    foreach ($this->loadPatterns() as $machine => $info) {
      $patterns[] = new ModuleAvailability(
        $machine,
        isset($info['label']) ? (string) $info['label'] : $machine,
        isset($info['purpose']) ? (string) $info['purpose'] : '',
        $this->moduleHandler->moduleExists($machine),
        isset($info['project_url']) ? (string) $info['project_url'] : NULL,
      );
    }

    return $patterns;
  }

  /**
   * Lazily parses and caches the VVJ pattern registry.
   *
   * @return array<string, array<string, mixed>>
   *   Pattern info keyed by module machine name.
   */
  private function loadPatterns(): array {
    if ($this->patterns !== NULL) {
      return $this->patterns;
    }
    $this->patterns = [];

    try {
      $dir = $this->pathResolver->getPath('module', 'apex_builder_compose');
    }
    catch (UnknownExtensionException) {
      return $this->patterns;
    }
    $file = $dir . '/data/vvj-patterns.yml';
    if (!is_file($file)) {
      return $this->patterns;
    }

    // Core's decoder has no parseFile equivalent. file_get_contents can still
    // fail on permissions; FALSE becomes NULL so the `is_array` guard catches
    // it rather than a TypeError reaching the decoder.
    $raw = file_get_contents($file);
    $data = $raw === FALSE ? NULL : Yaml::decode($raw);
    if (!is_array($data)) {
      return $this->patterns;
    }

    foreach ($data as $machine => $info) {
      if (is_string($machine) && is_array($info)) {
        $this->patterns[$machine] = $info;
      }
    }

    return $this->patterns;
  }

}
