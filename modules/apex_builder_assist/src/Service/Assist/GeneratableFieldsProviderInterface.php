<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

/**
 * Lists the fields AI Studio can fill for a content type.
 *
 * The single source of truth behind the "Skip fields" control: the panel
 * renders a checkbox per field here, and generation excludes the ones the
 * editor checks — so the checkboxes and what actually gets filled can never
 * drift, and each content type naturally shows its own fields.
 */
interface GeneratableFieldsProviderInterface {

  /**
   * The AI-fillable fields for a node bundle.
   *
   * @param string $bundle
   *   The node bundle machine name.
   *
   * @return list<\Drupal\apex_builder_assist\Model\GeneratableField>
   *   The fields the AI can fill, in display order; empty when the bundle is
   *   not assistable.
   */
  public function fields(string $bundle): array;

}
