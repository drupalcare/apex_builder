<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Generate;

use Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface;
use Drupal\apex_builder_compose\Service\Vvj\VvjPatternProviderInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;

/**
 * Generates a raw page spec from a brief via the AI gateway.
 *
 * The system prompt is the product's brain: it hands the model the live
 * section catalog and a strict JSON contract, and coaxes real marketing copy
 * rather than placeholders. Everything it returns is untrusted and validated
 * downstream, so the prompt optimizes for usefulness, not safety.
 */
final class SpecGenerator implements SpecGeneratorInterface {

  /**
   * Constructs a SpecGenerator.
   *
   * @param \Drupal\apex_builder_ai\Service\Gateway\AiGatewayInterface $gateway
   *   The provider-agnostic AI gateway (JSON mode).
   * @param \Drupal\apex_builder_compose\Service\Generate\ComposeCatalogBuilderInterface $catalog
   *   Builds the section-type catalog for the prompt.
   * @param \Drupal\apex_builder_compose\Service\Vvj\VvjPatternProviderInterface $patterns
   *   Lists the installed VVJ patterns for dynamic sections.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundleInfo
   *   Lists the content types a dynamic section may pull from.
   */
  public function __construct(
    private readonly AiGatewayInterface $gateway,
    private readonly ComposeCatalogBuilderInterface $catalog,
    private readonly VvjPatternProviderInterface $patterns,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->gateway->isAvailable();
  }

  /**
   * {@inheritdoc}
   */
  public function generate(string $brief): array {
    return $this->gateway->completeJson($this->systemPrompt(), $brief);
  }

  /**
   * Builds the system prompt: role, catalog, JSON contract, and rules.
   *
   * @return string
   *   The full system prompt.
   */
  private function systemPrompt(): string {
    $catalog = $this->catalog->build();
    $dynamic = $this->dynamicSections();

    return <<<PROMPT
    You are APEX Compose, a Drupal page designer. You lay out a landing page
    as an ordered list of sections, choosing from a fixed set of section types
    and writing the copy for each one.

    AVAILABLE SECTION TYPES — use only these "bundle" ids and field names:

    {$catalog}
    {$dynamic}
    Return a single JSON object of exactly this shape:

    {
      "sections": [
        {
          "bundle": "<a section-type id from the list above>",
          "fields": { "<a text field name>": "<the copy you write>" },
          "children": { "<a container field name>": [ <section objects> ] }
        }
      ]
    }

    Rules:
    - Use only the bundle ids and field names listed above. Anything not on
      the list is discarded, so never invent one.
    - "fields" values are plain text you write — headlines, body copy, button
      labels. Write real, specific, on-brief copy. Never output placeholders
      such as "Lorem ipsum", "[Your text here]", or "TODO".
    - The catalog is split into PAGE SECTIONS and CHILD SECTIONS. Use PAGE
      SECTIONS as top-level sections. A CHILD SECTION (e.g. a card) goes ONLY
      inside the container listed as its parent — never as a top-level section.
    - Only container sections use "children", keyed by a container field name
      from that bundle; a child's "bundle" must be one of its listed child
      types. Leaf sections omit "children".
    - Do not invent image URLs or link destinations; leave media slots empty.
    - Design a coherent page: usually open with a hero and end with a clear
      call to action. Honor explicit requests (counts, section types, order)
      exactly; otherwise choose the sections that best serve the brief.
    PROMPT;
  }

  /**
   * Builds the dynamic-sections prompt block, empty when no pattern is ready.
   *
   * @return string
   *   The prompt block, or an empty string when no VVJ pattern is installed.
   */
  private function dynamicSections(): string {
    $installed = $this->patterns->installed();
    if ($installed === []) {
      return '';
    }

    $patternLines = [];
    foreach ($installed as $pattern) {
      $patternLines[] = '  - ' . $pattern->id . ' (' . $pattern->label . '): ' . $pattern->purpose;
    }
    $typeLines = [];
    foreach ($this->bundleInfo->getBundleInfo('node') as $id => $info) {
      $label = isset($info['label']) ? (string) $info['label'] : (string) $id;
      $typeLines[] = '  - ' . $id . ' (' . $label . ')';
    }
    $patterns = implode("\n", $patternLines);
    $types = implode("\n", $typeLines);

    return <<<DYN

    DYNAMIC SECTIONS — to show LIVE content from a content type (e.g. "an
    accordion of our FAQs", "a slideshow of our team"), add a "views_bundle"
    section with a "view" object. Available patterns:
    {$patterns}
    Available content types (use one as "source"):
    {$types}
    Its shape:
      { "bundle": "views_bundle", "fields": { "pb_content_title": "..." },
        "view": { "pattern": "<pattern id>", "source": "<content type>", "count": <1-24> } }
    Use only a pattern id and content type from the lists above; pick the
    pattern that fits the content (accordion for Q&A, slideshow for images).

    DYN;
  }

}
