<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;

/**
 * Encodes a PageSpec into the validator's raw array shape.
 */
final class PageSpecEncoder implements PageSpecEncoderInterface {

  /**
   * {@inheritdoc}
   */
  public function encode(PageSpec $spec): array {
    return [
      'sections' => array_map(
        fn (SectionSpec $section): array => $this->encodeSection($section),
        $spec->sections,
      ),
    ];
  }

  /**
   * Encodes one section (recursing into its children).
   *
   * @param \Drupal\apex_builder_compose\Model\SectionSpec $section
   *   The section.
   *
   * @return array<string, mixed>
   *   The raw section: bundle, plus fields and children when non-empty.
   */
  private function encodeSection(SectionSpec $section): array {
    $out = ['bundle' => $section->bundle];

    if ($section->fields !== []) {
      $out['fields'] = $section->fields;
    }

    if ($section->children !== []) {
      $children = [];
      foreach ($section->children as $field => $sections) {
        $children[$field] = array_map(
          fn (SectionSpec $child): array => $this->encodeSection($child),
          $sections,
        );
      }
      $out['children'] = $children;
    }

    if ($section->view !== NULL) {
      $out['view'] = [
        'pattern' => $section->view->pattern->id,
        'source' => $section->view->sourceBundle,
        'count' => $section->view->count,
      ];
    }

    return $out;
  }

}
