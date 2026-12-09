<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Preview;

use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Renders a page spec as read-only preview cards with resolved labels.
 */
final class PageSpecPreviewBuilder implements PageSpecPreviewBuilderInterface {

  use StringTranslationTrait;

  /**
   * Characters of a field value shown in the preview before truncation.
   */
  private const PREVIEW_LENGTH = 200;

  /**
   * Constructs a PageSpecPreviewBuilder.
   *
   * @param \Drupal\apex_builder_compose\Service\Registry\BundleSchemaRegistryInterface $registry
   *   Resolves human labels for bundles and fields.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundleInfo
   *   Resolves human labels for the content type a dynamic section pulls from.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly BundleSchemaRegistryInterface $registry,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
    TranslationInterface $stringTranslation,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public function build(PageSpec $spec): array {
    if ($spec->sections === []) {
      return [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['apex-builder-compose__empty']],
        'text' => [
          '#plain_text' => $this->t(
            'The AI did not return any usable sections. Add more detail to your description and generate again.',
          ),
        ],
      ];
    }

    $list = [
      '#type' => 'html_tag',
      '#tag' => 'ol',
      '#attributes' => ['class' => ['apex-builder-compose__sections']],
    ];
    // Sections are a list<SectionSpec>; the int index is the card position, so
    // a string-key domain guard would be dead code that PHPStan then rejects.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($spec->sections as $index => $section) {
      $list['section_' . $index] = $this->buildSection($section, $index, TRUE);
    }

    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['apex-builder-compose__preview-inner']],
      'head' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['apex-builder-compose__preview-head']],
        'text' => [
          '#plain_text' => $this->formatPlural(
            count($spec->sections),
            'Proposed page — 1 section. Reorder or remove, then build.',
            'Proposed page — @count sections. Reorder or remove, then build.',
          ),
        ],
      ],
      'list' => $list,
    ];
  }

  /**
   * Builds one section card, recursing into its children.
   *
   * @param \Drupal\apex_builder_compose\Model\SectionSpec $section
   *   The section.
   * @param int $index
   *   The section's position among its siblings.
   * @param bool $topLevel
   *   TRUE for top-level sections, which carry a data-index for reordering.
   *
   * @return array<string, mixed>
   *   The section card render array.
   */
  private function buildSection(SectionSpec $section, int $index, bool $topLevel): array {
    $schema = $this->registry->getSchema($section->bundle);
    $bundleLabel = $schema !== NULL ? $schema->label : $section->bundle;

    $fieldLabels = [];
    if ($schema !== NULL) {
      foreach ($schema->fields as $field) {
        $fieldLabels[$field->name] = $field->label;
      }
    }

    $attributes = ['class' => ['apex-builder-compose__section']];
    if ($topLevel) {
      $attributes['data-index'] = (string) $index;
    }

    $card = [
      '#type' => 'html_tag',
      '#tag' => 'li',
      '#attributes' => $attributes,
      'head' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['apex-builder-compose__section-head']],
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#attributes' => ['class' => ['apex-builder-compose__bundle']],
          'text' => ['#plain_text' => $bundleLabel],
        ],
      ],
    ];

    if ($section->view !== NULL) {
      $card['dynamic'] = $this->buildDynamic($section->view);
    }

    if ($section->fields !== []) {
      $card['fields'] = $this->buildFields($section->fields, $fieldLabels);
    }

    // Children are keyed by container field machine name (a validated
    // array<string, list<SectionSpec>>); a key-type guard is dead code here.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($section->children as $field => $children) {
      $card['children_' . $field] = $this->buildChildren(
        $fieldLabels[$field] ?? $field,
        $children,
      );
    }

    return $card;
  }

  /**
   * Builds the "live content" badge for a dynamic (view) section.
   *
   * @param \Drupal\apex_builder_compose\Model\ViewSpec $view
   *   The view spec.
   *
   * @return array<string, mixed>
   *   The dynamic badge render array.
   */
  private function buildDynamic(ViewSpec $view): array {
    $bundles = $this->bundleInfo->getBundleInfo('node');
    $source = isset($bundles[$view->sourceBundle]['label'])
      ? (string) $bundles[$view->sourceBundle]['label']
      : $view->sourceBundle;

    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['apex-builder-compose__dynamic']],
      'text' => [
        '#markup' => $this->t(
          'Live content — @pattern of @source (up to @count items)',
          [
            '@pattern' => $view->pattern->label,
            '@source' => $source,
            '@count' => $view->count,
          ],
        ),
      ],
    ];
  }

  /**
   * Builds the definition list of a section's drafted field values.
   *
   * @param array<string, string> $fields
   *   Field machine name => value.
   * @param array<string, string> $labels
   *   Field machine name => human label.
   *
   * @return array<string, mixed>
   *   The fields render array.
   */
  private function buildFields(array $fields, array $labels): array {
    $list = [
      '#type' => 'html_tag',
      '#tag' => 'dl',
      '#attributes' => ['class' => ['apex-builder-compose__fields']],
    ];

    foreach ($fields as $name => $value) {
      $list['field_' . $name] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['apex-builder-compose__field']],
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'dt',
          '#attributes' => ['class' => ['apex-builder-compose__field-label']],
          'text' => ['#plain_text' => $labels[$name] ?? $name],
        ],
        'value' => [
          '#type' => 'html_tag',
          '#tag' => 'dd',
          '#attributes' => ['class' => ['apex-builder-compose__field-value']],
          'text' => ['#plain_text' => $this->truncate($value)],
        ],
      ];
    }

    return $list;
  }

  /**
   * Builds a container group holding a section's nested child cards.
   *
   * @param string $label
   *   The container field's human label.
   * @param list<\Drupal\apex_builder_compose\Model\SectionSpec> $children
   *   The child sections.
   *
   * @return array<string, mixed>
   *   The children render array.
   */
  private function buildChildren(string $label, array $children): array {
    $group = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['apex-builder-compose__children']],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['apex-builder-compose__children-label']],
        'text' => ['#plain_text' => $label],
      ],
    ];

    $list = [
      '#type' => 'html_tag',
      '#tag' => 'ol',
      '#attributes' => ['class' => ['apex-builder-compose__child-sections']],
    ];
    // Child sections are a list<SectionSpec>; the int index is the position, so
    // a string-key domain guard would be dead code that PHPStan then rejects.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($children as $index => $child) {
      $list['child_' . $index] = $this->buildSection($child, $index, FALSE);
    }
    $group['list'] = $list;

    return $group;
  }

  /**
   * Truncates a value for the scannable preview.
   *
   * @param string $value
   *   The full field value.
   *
   * @return string
   *   The value, truncated with an ellipsis when it exceeds the preview length.
   */
  private function truncate(string $value): string {
    if (mb_strlen($value) <= self::PREVIEW_LENGTH) {
      return $value;
    }

    return rtrim(mb_substr($value, 0, self::PREVIEW_LENGTH)) . '…';
  }

}
