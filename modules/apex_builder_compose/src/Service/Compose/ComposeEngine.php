<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Compose;

use Drupal\apex_builder_compose\Exception\PageRefusedException;
use Drupal\apex_builder_compose\Exception\TextFormatRefusedException;
use Drupal\apex_builder_compose\FieldRole;
use Drupal\apex_builder_compose\Model\PageSpec;
use Drupal\apex_builder_compose\Model\SectionSpec;
use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\PageRefusal;
use Drupal\apex_builder_compose\Service\Media\PlaceholderMediaProviderInterface;
use Drupal\apex_builder_compose\Service\Registry\FieldClassifierInterface;
use Drupal\apex_builder_compose\Service\Vvj\ViewBlockFactoryInterface;
use Drupal\content_moderation\ContentModerationState;
use Drupal\content_moderation\StateTransitionValidationInterface;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\field\FieldConfigInterface;
use Drupal\filter\FilterFormatInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Builds the paragraph tree for a validated page spec.
 *
 * Only ever receives a validated spec, so it can trust every bundle, field,
 * and nesting relationship. It sets text and link fields, recurses into
 * container children (including the nested accordion/tab bodies), and attaches
 * the ordered top-level paragraphs to the landing page.
 *
 * Rich text is stored in a format the composing account may use and the field
 * allows, never a fixed one: a format the editor cannot use is a format whose
 * HTML they could not have written by hand. Every format is resolved before
 * anything is saved, so a refusal leaves no orphan paragraphs.
 */
final class ComposeEngine implements ComposeEngineInterface {

  /**
   * The landing-page field that holds the composed sections.
   */
  private const HOST_FIELD = 'apex_sections';

  /**
   * The text format preferred for rich-text values, when it is usable.
   */
  private const PREFERRED_FORMAT = 'basic_html';

  /**
   * The field types whose values carry a text format.
   */
  private const TEXT_TYPES = ['text_long', 'text', 'text_with_summary'];

  /**
   * The resolved format per "bundle:field", for the compose in progress.
   *
   * @var array<string, string>
   */
  private array $formats = [];

  /**
   * Running count of image slots filled, so placeholders rotate per page.
   */
  private int $imageSlot = 0;

  /**
   * The lists the compose in progress could not make.
   *
   * @var list<string>
   */
  private array $missingLists = [];

  /**
   * Constructs a ComposeEngine.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Creates and saves paragraph entities.
   * @param \Drupal\apex_builder_compose\Service\Registry\FieldClassifierInterface $classifier
   *   Identifies which paragraph fields are image slots.
   * @param \Drupal\apex_builder_compose\Service\Media\PlaceholderMediaProviderInterface $placeholders
   *   Supplies placeholder media for empty image slots.
   * @param \Drupal\apex_builder_compose\Service\Vvj\ViewBlockFactoryInterface $viewFactory
   *   Builds the dynamic View block a views section embeds.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Reads each section's field definitions to resolve text formats.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The account composing, whose format access decides the text format.
   * @param \Drupal\content_moderation\StateTransitionValidationInterface|null $transitionValidation
   *   Says which states the account may use; NULL without Content Moderation.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FieldClassifierInterface $classifier,
    private readonly PlaceholderMediaProviderInterface $placeholders,
    private readonly ViewBlockFactoryInterface $viewFactory,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly AccountInterface $currentUser,
    private readonly ?StateTransitionValidationInterface $transitionValidation = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function compose(PageSpec $spec, NodeInterface $node, bool $append = FALSE): NodeInterface {
    if (!$node->hasField(self::HOST_FIELD)) {
      throw new \InvalidArgumentException(sprintf(
        'The node has no "%s" field to compose into.',
        self::HOST_FIELD,
      ));
    }

    // Every refusal must come before any save.
    $this->refuseSharedLanguages($node, $append);
    $this->formats = [];
    $this->resolveFormats($spec->sections, $this->usableFormats());

    $this->startUnpublished($node);

    $this->imageSlot = 0;
    $this->missingLists = [];
    $paragraphs = [];
    foreach ($spec->sections as $section) {
      $paragraphs[] = $this->buildParagraph($section);
    }

    if ($append) {
      $field = $node->get(self::HOST_FIELD);
      foreach ($paragraphs as $paragraph) {
        $field->appendItem($paragraph);
      }
    }
    else {
      $node->set(self::HOST_FIELD, $paragraphs);
    }

    $node->save();

    return $node;
  }

  /**
   * {@inheritdoc}
   */
  public function missingLists(): array {
    return $this->missingLists;
  }

  /**
   * Refuses a build that would change the other languages.
   *
   * A site can switch translation off per field. The languages then share one
   * value, so sections built for one replace the sections of all, the original
   * language included, and a new translation can only be a draft by taking the
   * live page offline. Adding sections in the original language stays possible:
   * it does what adding one by hand does.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The page, in the language being built.
   * @param bool $append
   *   TRUE when sections are added, FALSE when they are replaced.
   *
   * @throws \Drupal\apex_builder_compose\Exception\PageRefusedException
   *   When the build would change the other languages.
   */
  private function refuseSharedLanguages(NodeInterface $node, bool $append): void {
    if (count($node->getTranslationLanguages()) > 1
      && !($append && $node->isDefaultTranslation())
      && !$node->get(self::HOST_FIELD)->getFieldDefinition()->isTranslatable()) {
      throw new PageRefusedException(PageRefusal::SharedSections);
    }
    if ($node->isNewTranslation()
      && $node->isPublished()
      && !$node->get('status')->getFieldDefinition()->isTranslatable()) {
      throw new PageRefusedException(PageRefusal::SharedStatus);
    }
  }

  /**
   * Makes a new page, or a new translation, start unpublished.
   *
   * Content Moderation sets the published status from the moderation state on
   * save, so in a workflow that starts published the state has to change, not
   * only the status. A translation starts with the state of its source, so it
   * always goes to 'draft', a state every moderation workflow has.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The page about to be saved.
   *
   * @throws \Drupal\apex_builder_compose\Exception\PageRefusedException
   *   When the account may not use the draft state. Core's node form refuses
   *   the same.
   */
  private function startUnpublished(NodeInterface $node): void {
    if (!$node->isNew() && !$node->isNewTranslation()) {
      return;
    }

    $state = $node->hasField('moderation_state')
      ? $node->get('moderation_state')->value
      : NULL;
    if ($state === NULL) {
      $node->setUnpublished();
      return;
    }

    $allowed = [];
    foreach ($this->transitionValidation?->getValidTransitions($node, $this->currentUser) ?? [] as $transition) {
      $allowed[$transition->to()->id()] = $transition->to();
    }
    $initial = $node->isNew() ? ($allowed[$state] ?? NULL) : NULL;
    $target = $initial instanceof ContentModerationState && !$initial->isPublishedState()
      ? $state
      : 'draft';
    if (!isset($allowed[$target])) {
      throw new PageRefusedException(PageRefusal::NoDraft);
    }
    // Setting the state sets the published status with it.
    $node->set('moderation_state', $target);
  }

  /**
   * {@inheritdoc}
   */
  public function hasUsableTextFormat(): bool {
    return $this->usableFormats() !== [];
  }

  /**
   * Resolves the text format for every rich-text field in the sections.
   *
   * @param list<\Drupal\apex_builder_compose\Model\SectionSpec> $sections
   *   The sections, walked recursively through their children.
   * @param array<string, \Drupal\filter\FilterFormatInterface> $usable
   *   The formats the account may use, keyed by id, in weight order.
   *
   * @throws \Drupal\apex_builder_compose\Exception\TextFormatRefusedException
   *   When a field allows none of the usable formats.
   */
  private function resolveFormats(array $sections, array $usable): void {
    foreach ($sections as $section) {
      $definitions = $this->entityFieldManager
        ->getFieldDefinitions('paragraph', $section->bundle);
      // Field names come from a validated array<string, string>.
      // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
      foreach (array_keys($section->fields) as $name) {
        $definition = $definitions[$name] ?? NULL;
        if ($definition === NULL
          || !in_array($definition->getType(), self::TEXT_TYPES, TRUE)) {
          continue;
        }
        $key = $section->bundle . ':' . $name;
        $this->formats[$key] ??= $this->formatFor($definition, $usable)
          ?? throw new TextFormatRefusedException($section->bundle, $name);
      }
      // Container fields come from a validated array<string,
      // list<SectionSpec>>.
      // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
      foreach ($section->children as $childSections) {
        $this->resolveFormats($childSections, $usable);
      }
    }
  }

  /**
   * Picks the format for one rich-text field.
   *
   * The preferred format when it is usable and allowed, else the first usable
   * allowed one by weight.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The text field definition.
   * @param array<string, \Drupal\filter\FilterFormatInterface> $usable
   *   The formats the account may use, keyed by id, in weight order.
   *
   * @return string|null
   *   The format id, or NULL when the field allows none of them.
   */
  private function formatFor(FieldDefinitionInterface $definition, array $usable): ?string {
    // Core's TextItemBase: an empty allowed_formats means "any format".
    $allowed = $definition->getSetting('allowed_formats');
    $allowed = is_array($allowed) ? array_filter($allowed, 'is_string') : [];
    $candidates = $allowed === []
      ? array_keys($usable)
      : array_values(array_intersect(array_keys($usable), $allowed));

    if (in_array(self::PREFERRED_FORMAT, $candidates, TRUE)) {
      return self::PREFERRED_FORMAT;
    }

    return $candidates[0] ?? NULL;
  }

  /**
   * Lists the filtered formats the composing account may use.
   *
   * Access is core's own decision (`FilterFormat::access('use')`). A format
   * with no HTML restriction at all (full_html) is left out: composed copy is
   * AI output, and the project promises it is stored through a filtered
   * format.
   *
   * Loaded from storage rather than through
   * \Drupal\filter\FilterFormatRepositoryInterface, which exists only from
   * Drupal 11.4 while this module supports 11.3; `filter_formats()` is
   * deprecated from 11.4. Same query and order as that repository. Move to
   * the repository when the floor reaches 11.4.
   *
   * @return array<string, \Drupal\filter\FilterFormatInterface>
   *   The usable formats, keyed by id, in weight order.
   */
  private function usableFormats(): array {
    /** @var array<string, \Drupal\filter\FilterFormatInterface> $formats */
    $formats = $this->entityTypeManager->getStorage('filter_format')
      ->loadByProperties(['status' => TRUE]);
    uasort($formats, [ConfigEntityBase::class, 'sort']);

    return array_filter(
      $formats,
      fn(FilterFormatInterface $format): bool => $format->getHtmlRestrictions() !== FALSE
        && $format->access('use', $this->currentUser),
    );
  }

  /**
   * Recursively builds and saves a paragraph for a section.
   *
   * @param \Drupal\apex_builder_compose\Model\SectionSpec $section
   *   The validated section.
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The saved paragraph.
   */
  private function buildParagraph(SectionSpec $section): ParagraphInterface {
    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $this->entityTypeManager->getStorage('paragraph')
      ->create(['type' => $section->bundle]);

    // Field names come from a validated array<string, string>; a key-type
    // guard would be dead code that PHPStan then rejects.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($section->fields as $name => $value) {
      if ($paragraph->hasField($name)) {
        $paragraph->set($name, $this->fieldValue($paragraph, $name, $value));
      }
    }

    // Container fields come from a validated array<string, list<SectionSpec>>.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($section->children as $field => $childSections) {
      if (!$paragraph->hasField($field)) {
        continue;
      }
      $children = [];
      foreach ($childSections as $childSection) {
        $children[] = $this->buildParagraph($childSection);
      }
      $paragraph->set($field, $children);
    }

    $this->fillImageSlots($paragraph);
    $this->fillView($paragraph, $section);

    $paragraph->save();

    return $paragraph;
  }

  /**
   * Builds and embeds the dynamic View block for a views section.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph being built.
   * @param \Drupal\apex_builder_compose\Model\SectionSpec $section
   *   The section, whose view spec (if any) is built and embedded.
   */
  private function fillView(ParagraphInterface $paragraph, SectionSpec $section): void {
    if ($section->view === NULL) {
      return;
    }
    $ref = $this->viewFactory->create($section->view);
    if ($ref === NULL) {
      $this->missingLists[] = $this->listName($section->view);
      return;
    }

    // Find the paragraph's views-reference field, whatever it is named.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($paragraph->getFieldDefinitions() as $name => $definition) {
      if ($definition instanceof FieldConfigInterface
        && $definition->getType() === 'viewsreference') {
        $paragraph->set($name, [
          'target_id' => $ref['view_id'],
          'display_id' => $ref['display_id'],
        ]);
        return;
      }
    }
    $this->missingLists[] = $this->listName($section->view);
  }

  /**
   * Names a list and its View, for a message.
   *
   * @param \Drupal\apex_builder_compose\Model\ViewSpec $spec
   *   The view spec.
   *
   * @return string
   *   The content type, the pattern and the machine name of the View.
   */
  private function listName(ViewSpec $spec): string {
    return sprintf('%s %s (%s)', $spec->sourceBundle, $spec->pattern->label, $spec->viewId());
  }

  /**
   * Fills a paragraph's empty image slots with rotating placeholder media.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph being built.
   */
  private function fillImageSlots(ParagraphInterface $paragraph): void {
    // Field names are typed array keys; a domain guard would be dead code.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($paragraph->getFieldDefinitions() as $name => $definition) {
      if (!$definition instanceof FieldConfigInterface) {
        continue;
      }
      $target = $definition->getSetting('target_type');
      $role = $this->classifier->classify(
        $definition->getType(),
        is_string($target) ? $target : NULL,
      );
      if ($role !== FieldRole::Image) {
        continue;
      }
      $mediaBundle = $this->firstMediaBundle($definition);
      if ($mediaBundle === NULL) {
        continue;
      }
      $id = $this->placeholders->placeholder($mediaBundle, $this->imageSlot);
      if ($id !== NULL) {
        $paragraph->set($name, ['target_id' => $id]);
        $this->imageSlot++;
      }
    }
  }

  /**
   * Reads the first media bundle an image field accepts.
   *
   * @param \Drupal\field\FieldConfigInterface $definition
   *   The image field definition.
   *
   * @return string|null
   *   The media bundle machine name, or NULL when none is declared.
   */
  private function firstMediaBundle(FieldConfigInterface $definition): ?string {
    $handler = $definition->getSetting('handler_settings');
    $targets = is_array($handler) ? ($handler['target_bundles'] ?? NULL) : NULL;
    if (!is_array($targets) || $targets === []) {
      return NULL;
    }
    $keys = array_keys($targets);

    return (string) reset($keys);
  }

  /**
   * Formats a field value for the field's type.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph the field belongs to.
   * @param string $name
   *   The field machine name.
   * @param string $value
   *   The validated text value.
   *
   * @return array<string, string>|string
   *   The value shaped for the field type.
   */
  private function fieldValue(ParagraphInterface $paragraph, string $name, string $value): array|string {
    $type = $paragraph->get($name)->getFieldDefinition()->getType();

    return match ($type) {
      'text_long', 'text', 'text_with_summary' => [
        'value' => $value,
        'format' => $this->resolvedFormat($paragraph, $name),
      ],
      // The AI writes the link text; the editor adds the destination.
      'link' => ['uri' => 'route:<nolink>', 'title' => $value],
      default => $value,
    };
  }

  /**
   * Returns the text format resolved up front for one field.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph the field belongs to.
   * @param string $name
   *   The field machine name.
   *
   * @return string
   *   The text format id.
   *
   * @throws \LogicException
   *   When resolveFormats() did not resolve one; that is a logic error.
   */
  private function resolvedFormat(ParagraphInterface $paragraph, string $name): string {
    return $this->formats[$paragraph->bundle() . ':' . $name]
      ?? throw new \LogicException(sprintf(
        'No text format was resolved for %s:%s.',
        $paragraph->bundle(),
        $name,
      ));
  }

}
