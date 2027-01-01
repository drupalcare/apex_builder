<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Exception;

use Drupal\apex_builder_compose\PageRefusal;

/**
 * Compose refused a page before anything was saved.
 *
 * The caller builds its own message from the reason.
 */
final class PageRefusedException extends \RuntimeException {

  /**
   * Constructs a PageRefusedException.
   *
   * @param \Drupal\apex_builder_compose\PageRefusal $reason
   *   Why the page was refused.
   */
  public function __construct(public readonly PageRefusal $reason) {
    parent::__construct('The page was refused and nothing was built: ' . $reason->name . '.');
  }

}
