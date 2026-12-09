<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\apex_builder_assist\Model\AssistProfile;

/**
 * Ships the canonical AI Assist profiles for the assistable content types.
 *
 * Each entry names the content type and maps its assistable fields to a plain
 * role description. Only prose fields worth AI drafting are listed — factual
 * or structured fields (phone, price, address) are intentionally omitted.
 *
 * Landing pages are deliberately absent: their content is composed from
 * paragraph sections by AI Compose, not drafted field-by-field, so the Studio
 * panel does not appear on them.
 */
final class AssistProfileProvider implements AssistProfileProviderInterface {

  /**
   * Profiles keyed by node bundle.
   *
   * Shape: bundle => ['label' => string, 'fields' => array<string, string>].
   *
   * @var array<string, array{label: string, fields: array<string, string>}>
   */
  private const PROFILES = [
    'apex_page' => [
      'label' => 'a website page',
      'fields' => [
        'apex_body' => 'the page body content',
        'apex_summary' => 'a one-sentence page summary',
      ],
    ],
    'apex_article' => [
      'label' => 'an article or blog post',
      'fields' => [
        'apex_body' => 'the article body',
        'apex_summary' => 'a one-sentence article summary',
      ],
    ],
    'apex_announcement' => [
      'label' => 'an announcement',
      'fields' => [
        'apex_body' => 'the announcement body',
        'apex_summary' => 'a one-sentence announcement summary',
      ],
    ],
    'apex_person' => [
      'label' => 'a team member profile',
      'fields' => [
        'apex_body' => 'the professional biography, two or three short paragraphs',
        'apex_summary' => 'a one-line professional tagline',
      ],
    ],
    'apex_case_study' => [
      'label' => 'a client case study',
      'fields' => [
        'apex_body' => 'the case study overview',
        'apex_case_study_challenge' => 'the challenge the client faced',
        'apex_case_study_approach' => 'the approach taken to solve the challenge',
        'apex_case_study_results' => 'the measurable results achieved',
        'apex_case_study_metrics' => 'the key metrics and outcomes',
        'apex_summary' => 'a one-sentence case study summary',
      ],
    ],
    'apex_event' => [
      'label' => 'an event',
      'fields' => [
        'apex_body' => 'the event description',
        'apex_summary' => 'a one-sentence event summary',
      ],
    ],
    'apex_faq' => [
      'label' => 'a frequently asked question entry',
      'fields' => [
        'apex_faq_question' => 'the question, phrased the way a visitor would ask it',
        'apex_faq_answer' => 'a clear, concise answer',
        'apex_meta_description' => 'an SEO meta description for the FAQ',
      ],
    ],
    'apex_location' => [
      'label' => 'a physical location',
      'fields' => [
        'apex_body' => 'the location description',
        'apex_summary' => 'a one-sentence location summary',
      ],
    ],
    'apex_resource' => [
      'label' => 'a downloadable resource',
      'fields' => [
        'apex_body' => 'the resource description',
        'apex_summary' => 'a one-sentence resource summary',
      ],
    ],
    'apex_service' => [
      'label' => 'a service offering',
      'fields' => [
        'apex_body' => 'the service description',
        'apex_service_deliverables' => 'what the service delivers to the client',
        'apex_summary' => 'a one-sentence service summary',
      ],
    ],
    // apex_testimonial has no profile on purpose. A testimonial is an
    // attributed human statement; an AI-written one is a fake endorsement
    // (FTC 16 CFR Part 465). See apex_builder_testimonial/README.md.
  ];

  /**
   * {@inheritdoc}
   */
  public function getProfile(string $bundle): ?AssistProfile {
    $profile = self::PROFILES[$bundle] ?? NULL;
    if ($profile === NULL) {
      return NULL;
    }

    // The body-length control governs the one primary long-form field.
    $bodyField = match (TRUE) {
      isset($profile['fields']['apex_body']) => 'apex_body',
      isset($profile['fields']['apex_faq_answer']) => 'apex_faq_answer',
      default => NULL,
    };

    return new AssistProfile(
      $bundle,
      $profile['label'],
      $profile['fields'],
      $bodyField,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function hasProfile(string $bundle): bool {
    return isset(self::PROFILES[$bundle]);
  }

}
