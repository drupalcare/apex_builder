<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;

/**
 * One private CSS class per page, on every content type (owner, 2026-11-01).
 *
 * A base field, so every node type has it, including types added later. It is
 * never displayed: its value is added as a class to the node's wrapper and to
 * the page's body, so a theme can scope a page's special design to that page
 * alone instead of hanging rules on a node id, a path or a template name.
 *
 * Accepted: letters, numbers and dashes, no white space. The form refuses
 * anything else, and a value saved by code is cleaned on presave, so the class
 * printed in the markup can always be trusted.
 */
final class ApexBuilderCssClassHooks {

  use StringTranslationTrait;

  /**
   * The field's machine name.
   */
  public const FIELD = 'apex_css_class';

  /**
   * What the value may contain.
   */
  public const PATTERN = '/^[A-Za-z0-9-]*$/';

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Adds the CSS class field to every content type.
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   *   The field, keyed by its name, for the node entity type only.
   */
  #[Hook('entity_base_field_info')]
  public function baseFieldInfo(EntityTypeInterface $entity_type): array {
    if ($entity_type->id() !== 'node') {
      return [];
    }
    return [self::FIELD => self::definition()];
  }

  /**
   * The field definition, shared by the hook and the post update.
   */
  public static function definition(): BaseFieldDefinition {
    return BaseFieldDefinition::create('string')
      ->setLabel(t('CSS class'))
      ->setDescription(t('A private class for this page only, used by the theme to style anything special on it. It is never shown to visitors: it is added to the page wrapper and the page body. Use letters, numbers and dashes only, with no spaces, for example about-page. Leave it empty when the page needs no special design.'))
      ->setTranslatable(FALSE)
      ->setRevisionable(TRUE)
      ->setSetting('max_length', 128)
      ->addPropertyConstraints('value', [
        'Regex' => [
          'pattern' => self::PATTERN,
          'message' => t('The CSS class may contain only letters, numbers and dashes, with no spaces.'),
        ],
      ])
      // Always the last field on the edit form; never on a view display.
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 1000,
        'settings' => ['size' => 40, 'placeholder' => 'about-page'],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', FALSE);
  }

  /**
   * Cleans a value saved by code, which skips form validation.
   */
  #[Hook('node_presave')]
  public function presave(EntityInterface $node): void {
    if (!$node instanceof NodeInterface || !$node->hasField(self::FIELD)) {
      return;
    }
    $value = (string) $node->get(self::FIELD)->value;
    $clean = self::clean($value);
    if ($clean !== $value) {
      $node->set(self::FIELD, $clean === '' ? NULL : $clean);
    }
  }

  /**
   * Adds the class to the body on the node's own page.
   *
   * @param array<string, mixed> $variables
   *   The html template variables, by reference.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $class = self::of($this->routeMatch->getParameter('node'));
    if ($class !== '') {
      $variables['attributes']['class'][] = $class;
    }
  }

  /**
   * The node's class, cleaned, or an empty string.
   *
   * The node wrapper gets it from ApexBuilderCtHooks::preprocessNode(): a
   * module may implement preprocess_node only once.
   */
  public static function of(mixed $node): string {
    if (!$node instanceof NodeInterface || !$node->hasField(self::FIELD)) {
      return '';
    }
    return self::clean((string) $node->get(self::FIELD)->value);
  }

  /**
   * Keeps letters, numbers and dashes only.
   */
  public static function clean(string $value): string {
    return (string) preg_replace('/[^A-Za-z0-9-]/', '', $value);
  }

}
