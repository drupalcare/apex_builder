<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Stub;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface;

/**
 * Returns a page spec the test chose, and records what it was given.
 *
 * With no section modules the real validator's registry is empty and drops
 * everything, so the tool only reaches its "no sections this site can build"
 * answer; `ComposePageSuccessTest` keeps the real validator for that. This
 * stub makes the other branch reachable (a plan that survived validation), so
 * the new-node, unpublished, never-append rules can be measured without the
 * landing-page section stack.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SpecValidatorStub implements SpecValidatorInterface {

  /**
   * The spec returned to the caller.
   */
  public PageSpec $spec;

  /**
   * The raw array received, so a test can prove the plan went through here.
   *
   * @var array<string, mixed>|null
   */
  public ?array $received = NULL;

  /**
   * Constructs the stub with an empty spec.
   */
  public function __construct() {
    $this->spec = new PageSpec();
  }

  /**
   * {@inheritdoc}
   */
  public function validate(array $raw): PageSpec {
    $this->received = $raw;

    return $this->spec;
  }

}
