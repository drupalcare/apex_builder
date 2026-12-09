<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\Model\DocumentRequest;

/**
 * Drafts every AI field of a content type from a single brief.
 */
interface DocumentGeneratorInterface {

  /**
   * Whether document generation can run (a provider is available).
   *
   * @return bool
   *   TRUE when the AI gateway is available.
   */
  public function isAvailable(): bool;

  /**
   * Generates text for every assistable field of the request's content type.
   *
   * @param \Drupal\apex_builder_assist\Model\DocumentRequest $request
   *   The document request.
   *
   * @return array<string, string>
   *   Field machine name => generated text, for each field the model returned.
   *   Fields the model omitted or left empty are absent.
   *
   * @throws \InvalidArgumentException
   *   When the content type has no assist profile.
   * @throws \RuntimeException
   *   When no provider is available or the model returns no valid JSON.
   */
  public function generate(DocumentRequest $request): array;

}
