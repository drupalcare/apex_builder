<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Unit\Service\Assist;

use Drupal\apex_builder_assist\GeneratableFieldKind;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\apex_builder_assist\Service\Assist\GeneratableFieldsProvider;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Proves the generatable-fields provider lists a type's prose fields.
 */
#[Group('apex_builder_assist')]
#[CoversClass(GeneratableFieldsProvider::class)]
final class GeneratableFieldsProviderTest extends UnitTestCase {

  /**
   * A bundle's prose fields are listed with resolved labels.
   */
  public function testListsProseFieldsWithLabels(): void {
    $profiles = $this->createMock(AssistProfileProviderInterface::class);
    $profiles->method('getProfile')->willReturn(new AssistProfile(
      'apex_article',
      'an article',
      ['apex_body' => 'the body', 'apex_summary' => 'the summary'],
      'apex_body',
    ));

    $fieldManager = $this->createMock(EntityFieldManagerInterface::class);
    $fieldManager->method('getFieldDefinitions')->willReturn([
      'apex_body' => $this->definition('Body'),
      'apex_summary' => $this->definition('Summary'),
    ]);

    $fields = (new GeneratableFieldsProvider($profiles, $fieldManager))->fields('apex_article');

    // Title (base field) leads, then the prose fields.
    $this->assertCount(3, $fields);
    $this->assertSame('title', $fields[0]->name);
    $this->assertSame(GeneratableFieldKind::Title, $fields[0]->kind);
    $this->assertSame('apex_body', $fields[1]->name);
    $this->assertSame('Body', $fields[1]->label);
    $this->assertSame(GeneratableFieldKind::Prose, $fields[1]->kind);
    $this->assertSame('Summary', $fields[2]->label);
  }

  /**
   * A non-assistable bundle yields no fields.
   */
  public function testUnassistableBundleIsEmpty(): void {
    $profiles = $this->createMock(AssistProfileProviderInterface::class);
    $profiles->method('getProfile')->willReturn(NULL);
    $fieldManager = $this->createMock(EntityFieldManagerInterface::class);

    $this->assertSame([], (new GeneratableFieldsProvider($profiles, $fieldManager))->fields('page'));
  }

  /**
   * Builds a field definition mock with a label.
   *
   * @param string $label
   *   The field label.
   *
   * @return \Drupal\Core\Field\FieldDefinitionInterface
   *   The mock.
   */
  private function definition(string $label): FieldDefinitionInterface {
    $definition = $this->createMock(FieldDefinitionInterface::class);
    $definition->method('getLabel')->willReturn($label);

    return $definition;
  }

}
