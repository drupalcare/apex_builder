<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;

/**
 * Plans a page: generates a raw spec, then validates it into a PageSpec.
 */
final class ComposePlanner implements ComposePlannerInterface {

  /**
   * Constructs a ComposePlanner.
   *
   * @param \Drupal\apex_builder_compose\Service\Generate\SpecGeneratorInterface $generator
   *   Generates the raw page spec from the brief.
   * @param \Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface $validator
   *   The trust boundary that turns raw JSON into a safe PageSpec.
   */
  public function __construct(
    private readonly SpecGeneratorInterface $generator,
    private readonly SpecValidatorInterface $validator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->generator->isAvailable();
  }

  /**
   * {@inheritdoc}
   */
  public function plan(string $brief): PageSpec {
    return $this->validator->validate($this->generator->generate($brief));
  }

}
