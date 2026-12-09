<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Unit\Service\Assist;

use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\AssistRequest;
use Drupal\apex_builder_assist\Service\Assist\AssistPromptBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests field-aware prompt construction.
 */
#[Group('apex_builder_assist')]
#[CoversClass(AssistPromptBuilder::class)]
final class AssistPromptBuilderTest extends TestCase {

  /**
   * The builder under test.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\AssistPromptBuilder
   */
  private AssistPromptBuilder $builder;

  /**
   * A sample profile used across tests.
   *
   * @var \Drupal\apex_builder_assist\Model\AssistProfile
   */
  private AssistProfile $profile;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->builder = new AssistPromptBuilder();
    $this->profile = new AssistProfile('apex_person', 'a team member profile', [
      'apex_body' => 'the professional biography',
    ]);
  }

  /**
   * A Draft prompt names the field role, content type, title, and context.
   */
  public function testDraftPromptIsFieldAware(): void {
    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Draft,
      title: 'Jane Doe',
      hint: 'warm and concise',
      context: ['Role' => 'CEO', 'Empty' => '  '],
    );

    $prompt = $this->builder->build($this->profile, $request);

    $this->assertStringContainsString('APEX design system', $prompt->system);
    $this->assertStringContainsString('the professional biography', $prompt->user);
    $this->assertStringContainsString('a team member profile', $prompt->user);
    $this->assertStringContainsString('Jane Doe', $prompt->user);
    $this->assertStringContainsString('warm and concise', $prompt->user);
    $this->assertStringContainsString('- Role: CEO', $prompt->user);
    // Empty context values are skipped.
    $this->assertStringNotContainsString('Empty', $prompt->user);
  }

  /**
   * A Draft prompt still works with no title, hint, or context.
   */
  public function testDraftPromptMinimal(): void {
    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Draft,
    );

    $prompt = $this->builder->build($this->profile, $request);

    $this->assertStringContainsString('Write the professional biography', $prompt->user);
    $this->assertStringNotContainsString('titled', $prompt->user);
    $this->assertStringNotContainsString('Use this context', $prompt->user);
  }

  /**
   * An Improve prompt asks to rewrite the current value.
   */
  public function testImprovePromptRewritesCurrentValue(): void {
    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Improve,
      currentValue: 'She is good at stuff.',
      hint: 'make it more formal',
    );

    $prompt = $this->builder->build($this->profile, $request);

    $this->assertStringContainsString('Rewrite the professional biography', $prompt->user);
    $this->assertStringContainsString('make it more formal', $prompt->user);
    $this->assertStringContainsString('She is good at stuff.', $prompt->user);
  }

  /**
   * Tone and a body word range appear in the prompt.
   */
  public function testToneAndWordRangeInPrompt(): void {
    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Draft,
      tone: 'Warm & human',
      minWords: 600,
      maxWords: 1200,
    );

    $prompt = $this->builder->build($this->profile, $request);

    $this->assertStringContainsString('warm & human tone', $prompt->user);
    $this->assertStringContainsString('roughly 600 to 1200 words', $prompt->user);
  }

  /**
   * A hard character cap wins over a word range in the prompt.
   */
  public function testCharCapTakesPrecedenceOverWords(): void {
    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_summary',
      operation: AssistOperation::Draft,
      minWords: 600,
      maxWords: 1200,
      maxChars: 160,
    );

    $prompt = $this->builder->build($this->profile, $request);

    $this->assertStringContainsString('under about 160 characters', $prompt->user);
    $this->assertStringNotContainsString('600 to 1200 words', $prompt->user);
  }

  /**
   * An unknown field falls back to a generic role rather than erroring.
   */
  public function testUnknownFieldFallsBackToGenericRole(): void {
    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'not_in_profile',
      operation: AssistOperation::Draft,
    );

    $prompt = $this->builder->build($this->profile, $request);

    $this->assertStringContainsString('the field content', $prompt->user);
  }

}
