<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Registry;

use Drupal\apex_builder_compose\Model\BundleGuidance;
use Drupal\apex_builder_compose\Placement;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Component\Serialization\Yaml;

/**
 * Reads bundle guidance from the shipped data/bundle-guidance.yml.
 */
final class GuidanceProvider implements GuidanceProviderInterface {

  /**
   * The parsed guidance, keyed by bundle; NULL until first read.
   *
   * @var array<string, \Drupal\apex_builder_compose\Model\BundleGuidance>|null
   */
  private ?array $guidance = NULL;

  /**
   * Constructs a GuidanceProvider.
   *
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Resolves the module path to locate the guidance file.
   */
  public function __construct(
    private readonly ExtensionPathResolver $pathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function get(string $bundle): ?BundleGuidance {
    return $this->all()[$bundle] ?? NULL;
  }

  /**
   * Lazily parses and caches the guidance file.
   *
   * @return array<string, \Drupal\apex_builder_compose\Model\BundleGuidance>
   *   Guidance keyed by bundle.
   */
  private function all(): array {
    if ($this->guidance !== NULL) {
      return $this->guidance;
    }
    $this->guidance = [];

    try {
      $dir = $this->pathResolver->getPath('module', 'apex_builder_compose');
    }
    catch (UnknownExtensionException) {
      return $this->guidance;
    }
    $file = $dir . '/data/bundle-guidance.yml';
    if (!is_file($file)) {
      return $this->guidance;
    }

    // Core's decoder has no parseFile equivalent. file_get_contents can still
    // fail on permissions; FALSE becomes NULL so the `is_array` guard catches
    // it rather than a TypeError reaching the decoder.
    $raw = file_get_contents($file);
    $data = $raw === FALSE ? NULL : Yaml::decode($raw);
    if (!is_array($data)) {
      return $this->guidance;
    }

    foreach ($data as $bundle => $entry) {
      if (!is_string($bundle) || !is_array($entry)) {
        continue;
      }
      $placement = isset($entry['placement']) && is_string($entry['placement'])
        ? Placement::tryFrom($entry['placement'])
        : NULL;
      $children = [];
      if (isset($entry['children']) && is_array($entry['children'])) {
        foreach ($entry['children'] as $child) {
          if (is_string($child)) {
            $children[] = $child;
          }
        }
      }
      $this->guidance[$bundle] = new BundleGuidance(
        isset($entry['description']) ? (string) $entry['description'] : NULL,
        isset($entry['category']) ? (string) $entry['category'] : NULL,
        !isset($entry['expose']) || (bool) $entry['expose'],
        $placement,
        isset($entry['hint']) ? (string) $entry['hint'] : NULL,
        $children,
      );
    }

    return $this->guidance;
  }

}
