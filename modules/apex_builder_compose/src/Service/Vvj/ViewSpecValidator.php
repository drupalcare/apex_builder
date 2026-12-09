<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;

/**
 * Validates raw AI view descriptors against installed patterns and bundles.
 */
final class ViewSpecValidator implements ViewSpecValidatorInterface {

  /**
   * The item count used when none is given.
   */
  private const DEFAULT_COUNT = 6;

  /**
   * The largest item count a dynamic block may request.
   */
  private const MAX_COUNT = 24;

  /**
   * Constructs a ViewSpecValidator.
   *
   * @param \Drupal\apex_builder_compose\Service\Vvj\VvjPatternProviderInterface $patterns
   *   Resolves and confirms installed VVJ patterns.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundleInfo
   *   Confirms the source content type exists.
   */
  public function __construct(
    private readonly VvjPatternProviderInterface $patterns,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $raw): ?ViewSpec {
    if (!is_array($raw)) {
      return NULL;
    }

    $patternId = $raw['pattern'] ?? NULL;
    if (!is_string($patternId)) {
      return NULL;
    }
    $pattern = $this->patterns->get($patternId);
    if ($pattern === NULL || !$pattern->installed) {
      return NULL;
    }

    $source = $raw['source'] ?? NULL;
    if (!is_string($source) || !isset($this->bundleInfo->getBundleInfo('node')[$source])) {
      return NULL;
    }

    return new ViewSpec($pattern, $source, $this->count($raw['count'] ?? NULL));
  }

  /**
   * Clamps the requested item count to a safe range.
   *
   * @param mixed $raw
   *   The raw count value.
   *
   * @return int
   *   The clamped count.
   */
  private function count(mixed $raw): int {
    $count = is_int($raw) ? $raw : (is_numeric($raw) ? (int) $raw : self::DEFAULT_COUNT);

    return max(1, min(self::MAX_COUNT, $count));
  }

}
