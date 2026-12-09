<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ExtensionPathResolver;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the VVJ pattern registry and checks which styles are installed.
 */
final class VvjPatternProvider implements VvjPatternProviderInterface {

  /**
   * The parsed patterns, keyed by id; NULL until first read.
   *
   * @var array<string, \Drupal\apex_builder_compose\Model\VvjPattern>|null
   */
  private ?array $patterns = NULL;

  /**
   * Constructs a VvjPatternProvider.
   *
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Resolves the module path to locate the pattern file.
   * @param \Drupal\Component\Plugin\PluginManagerInterface|null $styleManager
   *   The Views style plugin manager, or NULL when Views is not installed.
   */
  public function __construct(
    private readonly ExtensionPathResolver $pathResolver,
    private readonly ?PluginManagerInterface $styleManager = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function all(): array {
    if ($this->patterns !== NULL) {
      return $this->patterns;
    }
    $this->patterns = [];

    foreach ($this->read() as $id => $info) {
      $styleId = isset($info['style']) ? (string) $info['style'] : '';
      $this->patterns[$id] = new VvjPattern(
        $id,
        isset($info['label']) ? (string) $info['label'] : $id,
        isset($info['purpose']) ? (string) $info['purpose'] : '',
        $styleId,
        isset($info['project_url']) ? (string) $info['project_url'] : NULL,
        $styleId !== '' && $this->styleManager?->hasDefinition($styleId) === TRUE,
      );
    }

    return $this->patterns;
  }

  /**
   * {@inheritdoc}
   */
  public function installed(): array {
    return array_filter($this->all(), static fn (VvjPattern $p): bool => $p->installed);
  }

  /**
   * {@inheritdoc}
   */
  public function get(string $id): ?VvjPattern {
    return $this->all()[$id] ?? NULL;
  }

  /**
   * Reads the raw pattern registry from the shipped file.
   *
   * @return array<string, array<string, mixed>>
   *   Pattern info keyed by pattern id.
   */
  private function read(): array {
    try {
      $dir = $this->pathResolver->getPath('module', 'apex_builder_compose');
    }
    catch (UnknownExtensionException) {
      return [];
    }
    $file = $dir . '/data/vvj-patterns.yml';
    if (!is_file($file)) {
      return [];
    }
    $data = Yaml::parseFile($file);
    if (!is_array($data)) {
      return [];
    }

    $out = [];
    foreach ($data as $id => $info) {
      if (is_string($id) && is_array($info)) {
        $out[$id] = $info;
      }
    }

    return $out;
  }

}
