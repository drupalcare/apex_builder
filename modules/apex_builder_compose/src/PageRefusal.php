<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose;

/**
 * Why Compose refused to save a page.
 */
enum PageRefusal {

  // The languages share the sections, so the build would change them all.
  case SharedSections;

  // The languages share the published status of a page that is live.
  case SharedStatus;

  // The account may not move the page to the draft state.
  case NoDraft;

}
