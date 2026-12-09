<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Unit\Service\Registry;

use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Service\Registry\FieldClassifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests classification of paragraph fields into composition roles.
 */
#[Group('apex_builder_compose')]
#[CoversClass(FieldClassifier::class)]
final class FieldClassifierTest extends TestCase {

  /**
   * The classifier under test.
   *
   * @var \Drupal\apex_builder_compose\Service\Registry\FieldClassifier
   */
  private FieldClassifier $classifier;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->classifier = new FieldClassifier();
  }

  /**
   * Prose field types are Text (AI-fillable).
   */
  public function testTextTypes(): void {
    foreach (['text_long', 'string', 'string_long', 'text', 'text_with_summary'] as $type) {
      $this->assertSame(FieldRole::Text, $this->classifier->classify($type), $type);
    }
    $this->assertTrue($this->classifier->isAiFillable(FieldRole::Text));
  }

  /**
   * A link is its own role and is AI-fillable (the title).
   */
  public function testLink(): void {
    $this->assertSame(FieldRole::Link, $this->classifier->classify('link'));
    $this->assertTrue($this->classifier->isAiFillable(FieldRole::Link));
  }

  /**
   * A media reference is an image slot the editor supplies.
   */
  public function testMediaReferenceIsImage(): void {
    $role = $this->classifier->classify('entity_reference', 'media');
    $this->assertSame(FieldRole::Image, $role);
    $this->assertFalse($this->classifier->isAiFillable($role));
  }

  /**
   * Revision references and paragraph references are containers.
   */
  public function testContainers(): void {
    $this->assertSame(FieldRole::Children, $this->classifier->classify('entity_reference_revisions', 'paragraph'));
    $this->assertSame(FieldRole::Children, $this->classifier->classify('entity_reference', 'paragraph'));
  }

  /**
   * A reference to another entity type is a Reference (editor wires it).
   */
  public function testOtherReferenceIsReference(): void {
    $this->assertSame(FieldRole::Reference, $this->classifier->classify('entity_reference', 'node'));
    $this->assertSame(FieldRole::Reference, $this->classifier->classify('entity_reference', 'block_content'));
  }

  /**
   * List and boolean fields are non-content.
   */
  public function testChoiceAndStructural(): void {
    $this->assertSame(FieldRole::Choice, $this->classifier->classify('list_string'));
    $this->assertSame(FieldRole::Structural, $this->classifier->classify('boolean'));
    // Unknown types default to structural, never AI-fillable.
    $this->assertSame(FieldRole::Structural, $this->classifier->classify('some_custom_type'));
    $this->assertFalse($this->classifier->isAiFillable(FieldRole::Choice));
  }

}
