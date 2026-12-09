<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_ai_bridge\Stub;

use Drupal\apex_builder_assist\Model\AssistRequest;
use Drupal\apex_builder_assist\Service\Assist\AssistServiceInterface;

/**
 * An assist service whose answer -- or failure -- the test decides.
 *
 * Without an AI provider the tool returns early, so its real behavior (empty
 * current value means Draft or Improve, hint and tone surviving the trip, a
 * thrown error becoming a sentence) lies past the availability check. Both
 * answer and failure are settable: `assist()` throws for an unassistable
 * field, Improve with nothing to improve, and provider failure.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AssistServiceStub implements AssistServiceInterface {

  /**
   * Whether the gateway reports itself usable.
   */
  public bool $available = TRUE;

  /**
   * The text returned when no failure is set.
   */
  public string $text = 'A drafted answer.';

  /**
   * The exception to throw instead of answering, when set.
   */
  public ?\Throwable $failWith = NULL;

  /**
   * Every request received, in order.
   *
   * @var list<\Drupal\apex_builder_assist\Model\AssistRequest>
   */
  public array $requests = [];

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->available;
  }

  /**
   * {@inheritdoc}
   */
  public function assist(AssistRequest $request): string {
    $this->requests[] = $request;

    if ($this->failWith !== NULL) {
      throw $this->failWith;
    }

    return $this->text;
  }

}
