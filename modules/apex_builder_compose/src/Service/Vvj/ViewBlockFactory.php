<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Vvj;

use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\FieldConfigInterface;

/**
 * Builds Views blocks that render a content type with a VVJ style.
 */
final class ViewBlockFactory implements ViewBlockFactoryInterface {

  /**
   * The block display id every generated View uses.
   */
  private const DISPLAY_ID = 'block_1';

  /**
   * Field types usable as the pattern's body/content field.
   */
  private const BODY_TYPES = ['text_long', 'text_with_summary', 'string_long', 'text'];

  /**
   * Constructs a ViewBlockFactory.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads and saves View config entities.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $fieldManager
   *   Finds the source type's body field.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $fieldManager,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Security note: this creates (and replaces) a View config entity from a
   * Compose "Build" action gated by an editor-tier permission, not 'administer
   * views'. The crossing is bounded: the View id is deterministic
   * (self::viewId()) and the structure is templated here (fixed base table,
   * published-only filter, validated bundle/pattern/count, access 'none' over
   * public published nodes), so no caller-supplied config is injected. A
   * colliding id would replace an identically named View, which the apex_cmp_
   * prefix makes improbable.
   */
  public function create(ViewSpec $spec): ?array {
    try {
      $storage = $this->entityTypeManager->getStorage('view');
    }
    catch (\Exception) {
      return NULL;
    }

    $viewId = $this->viewId($spec);
    $existing = $storage->load($viewId);
    if ($existing !== NULL) {
      $existing->delete();
    }

    try {
      $storage->create([
        'id' => $viewId,
        'label' => sprintf('APEX Compose: %s (%s)', $spec->sourceBundle, $spec->pattern->label),
        'base_table' => 'node_field_data',
        'base_field' => 'nid',
        'display' => [
          'default' => [
            'display_plugin' => 'default',
            'id' => 'default',
            'display_title' => 'Default',
            'position' => 0,
            'display_options' => $this->displayOptions($spec),
          ],
          self::DISPLAY_ID => [
            'display_plugin' => 'block',
            'id' => self::DISPLAY_ID,
            'display_title' => 'Block',
            'position' => 1,
            'display_options' => ['display_extenders' => []],
          ],
        ],
      ])->save();
    }
    catch (\Exception) {
      return NULL;
    }

    return ['view_id' => $viewId, 'display_id' => self::DISPLAY_ID];
  }

  /**
   * Builds the default display options for a spec.
   *
   * @param \Drupal\apex_builder_compose\Model\ViewSpec $spec
   *   The view spec.
   *
   * @return array<string, mixed>
   *   The display options.
   */
  private function displayOptions(ViewSpec $spec): array {
    $fields = [
      'title' => $this->field('title', 'node_field_data'),
    ];
    $body = $this->bodyField($spec->sourceBundle);
    if ($body !== NULL) {
      $fields[$body] = $this->field($body, 'node__' . $body);
    }

    return [
      'title' => sprintf('%s %s', $spec->sourceBundle, $spec->pattern->label),
      'fields' => $fields,
      'filters' => [
        'status' => [
          'id' => 'status',
          'table' => 'node_field_data',
          'field' => 'status',
          'plugin_id' => 'boolean',
          'entity_type' => 'node',
          'entity_field' => 'status',
          'value' => '1',
        ],
        'type' => [
          'id' => 'type',
          'table' => 'node_field_data',
          'field' => 'type',
          'plugin_id' => 'bundle',
          'entity_type' => 'node',
          'entity_field' => 'type',
          'value' => [$spec->sourceBundle => $spec->sourceBundle],
        ],
      ],
      'sorts' => [
        'created' => [
          'id' => 'created',
          'table' => 'node_field_data',
          'field' => 'created',
          'plugin_id' => 'date',
          'entity_type' => 'node',
          'entity_field' => 'created',
          'order' => 'DESC',
        ],
      ],
      'style' => ['type' => $spec->pattern->styleId, 'options' => []],
      'row' => ['type' => 'fields'],
      'pager' => ['type' => 'some', 'options' => ['items_per_page' => $spec->count, 'offset' => 0]],
      'query' => ['type' => 'views_query'],
      'access' => ['type' => 'none'],
      'cache' => ['type' => 'tag'],
      'exposed_form' => ['type' => 'basic'],
    ];
  }

  /**
   * Builds a Views field handler config for a node field.
   *
   * @param string $name
   *   The field machine name.
   * @param string $table
   *   The field's Views table.
   *
   * @return array<string, mixed>
   *   The field handler config.
   */
  private function field(string $name, string $table): array {
    return [
      'id' => $name,
      'table' => $table,
      'field' => $name,
      'plugin_id' => 'field',
      'entity_type' => 'node',
      'entity_field' => $name,
      'label' => '',
    ];
  }

  /**
   * Finds a content type's primary body field for the pattern's content slot.
   *
   * @param string $bundle
   *   The node bundle.
   *
   * @return string|null
   *   The body field machine name, or NULL when the type has none.
   */
  private function bodyField(string $bundle): ?string {
    // Field names are typed array keys; a domain guard would be dead code.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($this->fieldManager->getFieldDefinitions('node', $bundle) as $name => $definition) {
      if ($definition instanceof FieldConfigInterface
        && in_array($definition->getType(), self::BODY_TYPES, TRUE)) {
        return $name;
      }
    }

    return NULL;
  }

  /**
   * Builds the deterministic, reusable View id for a spec.
   *
   * @param \Drupal\apex_builder_compose\Model\ViewSpec $spec
   *   The view spec.
   *
   * @return string
   *   The View config id.
   */
  private function viewId(ViewSpec $spec): string {
    $source = preg_replace('/[^a-z0-9_]/', '', strtolower($spec->sourceBundle)) ?? 'node';
    $source = (string) preg_replace('/^apex_/', '', $source);

    return sprintf('apex_cmp_%s_%s_%d', $source, $spec->pattern->id, $spec->count);
  }

}
