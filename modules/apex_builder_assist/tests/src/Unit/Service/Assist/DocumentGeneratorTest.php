<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Unit\Service\Assist;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\DocumentRequest;
use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\apex_builder_assist\Service\Assist\DocumentGenerator;
use Drupal\apex_builder_assist\Service\Assist\SentenceTrimmerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests whole-content-type document generation.
 */
#[Group('apex_builder_assist')]
#[CoversClass(DocumentGenerator::class)]
final class DocumentGeneratorTest extends TestCase {

  /**
   * The profile provider mock.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private AssistProfileProviderInterface $profileProvider;

  /**
   * The AI gateway mock.
   *
   * @var \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private AiGatewayInterface $gateway;

  /**
   * The sentence trimmer mock.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\SentenceTrimmerInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private SentenceTrimmerInterface $trimmer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->profileProvider = $this->createMock(AssistProfileProviderInterface::class);
    $this->gateway = $this->createMock(AiGatewayInterface::class);
    $this->trimmer = $this->createMock(SentenceTrimmerInterface::class);
  }

  /**
   * Builds the generator under test.
   *
   * @return \Drupal\apex_builder_assist\Service\Assist\DocumentGenerator
   *   The generator wired to the mocks.
   */
  private function generator(): DocumentGenerator {
    return new DocumentGenerator(
      $this->profileProvider,
      $this->gateway,
      $this->trimmer,
    );
  }

  /**
   * A two-field profile used across tests.
   *
   * @return \Drupal\apex_builder_assist\Model\AssistProfile
   *   The profile.
   */
  private function profile(): AssistProfile {
    return new AssistProfile('apex_person', 'a team member profile', [
      'apex_body' => 'the professional biography',
      'apex_summary' => 'a one-line tagline',
    ]);
  }

  /**
   * Returned JSON is mapped to fields, with hard-capped fields trimmed.
   */
  public function testGenerateMapsAndTrims(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->profile());
    $this->gateway->method('completeJson')->willReturn([
      'apex_body' => '  A full biography.  ',
      'apex_summary' => 'A tagline that runs long.',
    ]);
    $this->trimmer->expects($this->once())
      ->method('trim')
      ->with('A tagline that runs long.', 30)
      ->willReturn('A tagline');

    $result = $this->generator()->generate(new DocumentRequest(
      bundle: 'apex_person',
      brief: 'New CTO',
      fieldConstraints: ['apex_summary' => ['maxChars' => 30]],
    ));

    $this->assertSame(
      ['apex_body' => 'A full biography.', 'apex_summary' => 'A tagline'],
      $result,
    );
  }

  /**
   * Fields the model omits or leaves empty are absent from the result.
   */
  public function testMissingAndEmptyFieldsSkipped(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->profile());
    $this->gateway->method('completeJson')->willReturn([
      'apex_body' => 'Only the body came back.',
      'apex_summary' => '   ',
    ]);

    $result = $this->generator()->generate(
      new DocumentRequest(bundle: 'apex_person')
    );

    $this->assertSame(['apex_body' => 'Only the body came back.'], $result);
  }

  /**
   * An unknown content type is rejected before any model call.
   */
  public function testUnknownBundleThrows(): void {
    $this->profileProvider->method('getProfile')->willReturn(NULL);
    $this->gateway->expects($this->never())->method('completeJson');

    $this->expectException(\InvalidArgumentException::class);
    $this->generator()->generate(new DocumentRequest(bundle: 'page'));
  }

  /**
   * The prompt names every field key, its role, and its length constraint.
   */
  public function testPromptCarriesFieldsRolesAndConstraints(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->profile());

    $captured = '';
    $this->gateway->method('completeJson')
      ->willReturnCallback(function (string $system, string $user) use (&$captured): array {
        $captured = $user;
        return ['apex_body' => 'B', 'apex_summary' => 'S'];
      });

    $this->generator()->generate(new DocumentRequest(
      bundle: 'apex_person',
      brief: 'Seasoned fintech leader',
      tone: 'Warm & human',
      title: 'Dr. Maya Okonkwo',
      fieldConstraints: [
        'apex_body' => ['minWords' => 600, 'maxWords' => 1200],
        'apex_summary' => ['maxChars' => 160],
      ],
    ));

    $this->assertStringContainsString('"apex_body": the professional biography', $captured);
    $this->assertStringContainsString('(roughly 600 to 1200 words)', $captured);
    $this->assertStringContainsString('"apex_summary": a one-line tagline', $captured);
    $this->assertStringContainsString('(under about 160 characters)', $captured);
    $this->assertStringContainsString('Seasoned fintech leader', $captured);
    $this->assertStringContainsString('Dr. Maya Okonkwo', $captured);
    $this->assertStringContainsString('Warm & human', $captured);
  }

  /**
   * IsAvailable() delegates to the gateway.
   */
  public function testIsAvailableDelegates(): void {
    $this->gateway->method('isAvailable')->willReturn(TRUE);
    $this->assertTrue($this->generator()->isAvailable());
  }

}
