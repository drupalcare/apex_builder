<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Unit\Service\Assist;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\AssistPrompt;
use Drupal\apex_builder_assist\Model\AssistRequest;
use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\apex_builder_assist\Service\Assist\AssistPromptBuilderInterface;
use Drupal\apex_builder_assist\Service\Assist\AssistService;
use Drupal\apex_builder_assist\Service\Assist\SentenceTrimmerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the assist orchestrator: validation and gateway delegation.
 */
#[Group('apex_builder_assist')]
#[CoversClass(AssistService::class)]
final class AssistServiceTest extends TestCase {

  /**
   * The profile provider mock.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private AssistProfileProviderInterface $profileProvider;

  /**
   * The prompt builder mock.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\AssistPromptBuilderInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private AssistPromptBuilderInterface $promptBuilder;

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
    $this->promptBuilder = $this->createMock(AssistPromptBuilderInterface::class);
    $this->gateway = $this->createMock(AiGatewayInterface::class);
    $this->trimmer = $this->createMock(SentenceTrimmerInterface::class);
  }

  /**
   * Builds the service under test.
   *
   * @return \Drupal\apex_builder_assist\Service\Assist\AssistService
   *   The service wired to the mocks.
   */
  private function service(): AssistService {
    return new AssistService(
      $this->profileProvider,
      $this->promptBuilder,
      $this->gateway,
      $this->trimmer,
    );
  }

  /**
   * A sample profile that marks apex_body assistable.
   *
   * @return \Drupal\apex_builder_assist\Model\AssistProfile
   *   The profile.
   */
  private function bodyProfile(): AssistProfile {
    return new AssistProfile('apex_person', 'a team member profile', [
      'apex_body' => 'the professional biography',
    ]);
  }

  /**
   * IsAvailable() delegates to the gateway.
   */
  public function testIsAvailableDelegates(): void {
    $this->gateway->method('isAvailable')->willReturn(TRUE);
    $this->assertTrue($this->service()->isAvailable());
  }

  /**
   * A valid request returns the gateway response, trimmed.
   */
  public function testAssistReturnsTrimmedResponse(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->bodyProfile());
    $this->promptBuilder->method('build')
      ->willReturn(new AssistPrompt('system', 'user'));
    $this->gateway->method('complete')->willReturn("  Generated bio.  \n");

    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Draft,
    );

    $this->assertSame('Generated bio.', $this->service()->assist($request));
  }

  /**
   * A hard character cap routes the output through the trimmer.
   */
  public function testMaxCharsAppliesTrimmer(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->bodyProfile());
    $this->promptBuilder->method('build')
      ->willReturn(new AssistPrompt('system', 'user'));
    $this->gateway->method('complete')->willReturn('A long summary that exceeds.');
    $this->trimmer->expects($this->once())
      ->method('trim')
      ->with('A long summary that exceeds.', 20)
      ->willReturn('A long summary');

    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Draft,
      maxChars: 20,
    );

    $this->assertSame('A long summary', $this->service()->assist($request));
  }

  /**
   * With no cap, the trimmer is never called.
   */
  public function testNoCapSkipsTrimmer(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->bodyProfile());
    $this->promptBuilder->method('build')
      ->willReturn(new AssistPrompt('system', 'user'));
    $this->gateway->method('complete')->willReturn('Some text.');
    $this->trimmer->expects($this->never())->method('trim');

    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Draft,
    );

    $this->assertSame('Some text.', $this->service()->assist($request));
  }

  /**
   * A field with no profile is rejected before any model call.
   */
  public function testNonAssistableFieldThrows(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->bodyProfile());
    $this->gateway->expects($this->never())->method('complete');

    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_person_phone',
      operation: AssistOperation::Draft,
    );

    $this->expectException(\InvalidArgumentException::class);
    $this->service()->assist($request);
  }

  /**
   * An unknown bundle is rejected before any model call.
   */
  public function testUnknownBundleThrows(): void {
    $this->profileProvider->method('getProfile')->willReturn(NULL);
    $this->gateway->expects($this->never())->method('complete');

    $request = new AssistRequest(
      bundle: 'page',
      field: 'apex_body',
      operation: AssistOperation::Draft,
    );

    $this->expectException(\InvalidArgumentException::class);
    $this->service()->assist($request);
  }

  /**
   * Improve with no existing text is rejected before any model call.
   */
  public function testImproveWithoutTextThrows(): void {
    $this->profileProvider->method('getProfile')->willReturn($this->bodyProfile());
    $this->gateway->expects($this->never())->method('complete');

    $request = new AssistRequest(
      bundle: 'apex_person',
      field: 'apex_body',
      operation: AssistOperation::Improve,
      currentValue: '   ',
    );

    $this->expectException(\InvalidArgumentException::class);
    $this->service()->assist($request);
  }

}
