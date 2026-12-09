<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Stub;

use Drupal\apex_builder_compose\Service\Generate\SpecGeneratorInterface;

/**
 * A page-plan generator whose answer -- or failure -- the test decides.
 *
 * The AI half of `apex_compose_page`. Its return is still untrusted, so the
 * tool must hand it to the validator rather than the engine; this stub lets a
 * test prove it does.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SpecGeneratorStub implements SpecGeneratorInterface {

  /**
   * Whether the gateway reports itself usable.
   */
  public bool $available = TRUE;

  /**
   * The raw plan returned when no failure is set.
   *
   * @var array<string, mixed>
   */
  public array $plan = ['sections' => []];

  /**
   * The exception to throw instead of answering, when set.
   */
  public ?\Throwable $failWith = NULL;

  /**
   * Every brief received, in order.
   *
   * @var list<string>
   */
  public array $briefs = [];

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->available;
  }

  /**
   * {@inheritdoc}
   */
  public function generate(string $brief): array {
    $this->briefs[] = $brief;

    if ($this->failWith !== NULL) {
      throw $this->failWith;
    }

    return $this->plan;
  }

}
