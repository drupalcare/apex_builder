<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_assist\Unit\Service\Assist;

use Drupal\apex_builder_assist\Service\Assist\AssistProfileProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped content-type assist profiles.
 */
#[Group('apex_builder_assist')]
#[CoversClass(AssistProfileProvider::class)]
final class AssistProfileProviderTest extends TestCase {

  /**
   * Every assistable content-type bundle (landing pages are Compose-owned).
   *
   * @var list<string>
   */
  private const BUNDLES = [
    'apex_page', 'apex_article', 'apex_announcement', 'apex_person',
    'apex_case_study', 'apex_event', 'apex_faq',
    'apex_location', 'apex_resource', 'apex_service',
  ];

  /**
   * The provider under test.
   *
   * @var \Drupal\apex_builder_assist\Service\Assist\AssistProfileProvider
   */
  private AssistProfileProvider $provider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->provider = new AssistProfileProvider();
  }

  /**
   * All 10 assistable content types have a profile with a label and a field.
   */
  public function testEveryContentTypeHasProfile(): void {
    foreach (self::BUNDLES as $bundle) {
      $this->assertTrue($this->provider->hasProfile($bundle), $bundle);
      $profile = $this->provider->getProfile($bundle);
      $this->assertNotNull($profile, $bundle);
      $this->assertSame($bundle, $profile->bundle);
      $this->assertNotSame('', $profile->label, $bundle);
      $this->assertNotEmpty($profile->assistableFields(), $bundle);
    }
  }

  /**
   * A testimonial has no profile on purpose (an AI-written one is fake).
   */
  public function testTestimonialIsExcluded(): void {
    $this->assertFalse($this->provider->hasProfile('apex_testimonial'));
    $this->assertNull($this->provider->getProfile('apex_testimonial'));
  }

  /**
   * An unknown bundle has no profile.
   */
  public function testUnknownBundleHasNoProfile(): void {
    $this->assertFalse($this->provider->hasProfile('page'));
    $this->assertNull($this->provider->getProfile('page'));
  }

  /**
   * Landing pages are excluded — they are composed, not field-assisted.
   */
  public function testLandingPageIsExcluded(): void {
    $this->assertFalse($this->provider->hasProfile('apex_landing_page'));
    $this->assertNull($this->provider->getProfile('apex_landing_page'));
  }

  /**
   * Field roles are exposed and non-assistable fields report correctly.
   */
  public function testFieldRolesAndAssistability(): void {
    $person = $this->provider->getProfile('apex_person');
    $this->assertNotNull($person);
    $this->assertTrue($person->isAssistable('apex_body'));
    $this->assertStringContainsString('biography', (string) $person->fieldRole('apex_body'));
    $this->assertFalse($person->isAssistable('apex_person_phone'));
    $this->assertNull($person->fieldRole('apex_person_phone'));
  }

  /**
   * The body-length field resolves per content type.
   */
  public function testBodyFieldResolution(): void {
    $this->assertSame('apex_body', $this->provider->getProfile('apex_person')?->bodyField);
    $this->assertSame('apex_faq_answer', $this->provider->getProfile('apex_faq')?->bodyField);
  }

  /**
   * The case study exposes its distinctive challenge/results fields.
   */
  public function testCaseStudyStructuredFields(): void {
    $profile = $this->provider->getProfile('apex_case_study');
    $this->assertNotNull($profile);
    $this->assertTrue($profile->isAssistable('apex_case_study_challenge'));
    $this->assertTrue($profile->isAssistable('apex_case_study_results'));
  }

}
