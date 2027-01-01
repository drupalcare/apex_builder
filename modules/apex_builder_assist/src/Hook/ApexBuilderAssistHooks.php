<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Hook;

use Drupal\apex_builder_assist\Ajax\AssistFillCommand;
use Drupal\apex_builder_assist\Ajax\AssistPreviewCommand;
use Drupal\apex_builder_assist\AssistOperation;
use Drupal\apex_builder_ai\AiErrorResponse;
use Drupal\apex_builder_assist\GeneratableFieldKind;
use Drupal\apex_builder_assist\Model\AssistProfile;
use Drupal\apex_builder_assist\Model\AssistRequest;
use Drupal\apex_builder_assist\Model\DocumentRequest;
use Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface;
use Drupal\apex_builder_assist\Service\Assist\DocumentGeneratorInterface;
use Drupal\apex_builder_assist\Service\Assist\GeneratableFieldsProviderInterface;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\MessageCommand;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\field\FieldConfigInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Adds the AI Studio panel and per-field Improve controls to node forms.
 *
 * A single collapsible "AI Studio" panel under the Title lets an editor write
 * one brief, pick a tone and body length, and generate every prose field of
 * the content type at once. Each assistable field also gets a small "AI
 * Improve" button for targeted refinement.
 */
final class ApexBuilderAssistHooks {

  use StringTranslationTrait;

  /**
   * Body-length preset => [min words, max words]; max 0 means open-ended.
   */
  private const LENGTH_RANGES = [
    'short' => [300, 600],
    'medium' => [600, 1200],
    'long' => [1200, 0],
  ];

  /**
   * Constructs an ApexBuilderAssistHooks.
   *
   * @param \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface $profileProvider
   *   Provides the content type's assist profile.
   * @param \Drupal\apex_builder_assist\Service\Assist\DocumentGeneratorInterface $documentGenerator
   *   Used to check availability for the panel.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, for the assist permission check.
   * @param \Drupal\apex_builder_assist\Service\Assist\GeneratableFieldsProviderInterface $generatableFields
   *   Lists the AI-fillable fields for the "Skip fields" control.
   */
  public function __construct(
    private readonly AssistProfileProviderInterface $profileProvider,
    private readonly DocumentGeneratorInterface $documentGenerator,
    private readonly AccountInterface $currentUser,
    private readonly GeneratableFieldsProviderInterface $generatableFields,
  ) {}

  /**
   * Adds AI Studio controls to node add/edit forms.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_node_form_alter')]
  public function nodeFormAlter(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser->hasPermission('use apex builder ai assist')) {
      return;
    }

    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    $node = $formObject->getEntity();
    if (!$node instanceof NodeInterface) {
      return;
    }

    $profile = $this->profileProvider->getProfile($node->bundle());
    if ($profile === NULL) {
      return;
    }
    // Only after confirming this is an APEX Builder type do we run the
    // availability check, which reads config and probes provider keys — so
    // every other node form pays nothing.
    if (!$this->documentGenerator->isAvailable()) {
      return;
    }

    $this->addStudioPanel($form, $profile);

    foreach ($profile->assistableFields() as $field) {
      if (isset($form[$field]['widget'][0]['value'])) {
        $this->addImproveButton($form, $field);
      }
    }

    $form['#attached']['library'][] = 'apex_builder_assist/assist';
    $form['#entity_builders'][] = [self::class, 'fillImages'];
  }

  /**
   * Entity builder: fills empty, non-excluded image fields with a placeholder.
   *
   * @param string $entityType
   *   The entity type id.
   * @param \Drupal\node\NodeInterface $node
   *   The node being built from the form.
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function fillImages(string $entityType, NodeInterface $node, array &$form, FormStateInterface $form_state): void {
    $input = $form_state->getUserInput();
    // Opt-in only. Entity builders run on every Save, so without this gate a
    // normal Save would write a placeholder into any deliberately-empty image
    // field — including apex_social_image (the OG/Twitter image). The editor
    // must tick "Fill empty image fields" to enable it.
    if (empty($input['apex_studio_fill_images'])) {
      return;
    }
    $excluded = self::excludedFields($input);
    $fid = NULL;
    $resolved = FALSE;

    // Field names are typed array keys; a guard would be dead code here.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($node->getFieldDefinitions() as $name => $definition) {
      if (!$definition instanceof FieldConfigInterface
        || $definition->getType() !== 'image'
        || in_array($name, $excluded, TRUE)
        || !$node->get($name)->isEmpty()) {
        continue;
      }
      if (!$resolved) {
        $fid = \Drupal::service('apex_builder_assist.placeholder_image_provider')->placeholder();
        $resolved = TRUE;
      }
      if ($fid !== NULL) {
        $node->set($name, ['target_id' => $fid, 'alt' => 'Placeholder image']);
      }
    }
  }

  /**
   * Builds the collapsible AI Studio panel and places it under the Title.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\apex_builder_assist\Model\AssistProfile $profile
   *   The content type's assist profile.
   */
  private function addStudioPanel(array &$form, AssistProfile $profile): void {
    $form['apex_builder_studio'] = [
      '#type' => 'details',
      '#title' => $this->t('✨ AI Studio'),
      '#open' => TRUE,
      '#weight' => -4,
      '#attributes' => ['class' => ['apex-builder-studio']],
      'brief' => [
        '#type' => 'textarea',
        '#title' => $this->t('Tell the AI what to write'),
        '#rows' => 3,
        '#parents' => ['apex_studio_brief'],
        '#placeholder' => $this->t('Describe the topic, audience, key points and any must-haves. Leave blank to use the title.'),
      ],
      'tone' => [
        '#type' => 'select',
        '#title' => $this->t('Tone'),
        '#options' => [
          'Professional' => $this->t('Professional'),
          'Warm and human' => $this->t('Warm and human'),
          'Confident' => $this->t('Confident'),
          'Friendly' => $this->t('Friendly'),
          'Formal' => $this->t('Formal'),
        ],
        '#parents' => ['apex_studio_tone'],
      ],
      'length' => [
        '#type' => 'select',
        '#title' => $this->t('Body length'),
        '#options' => [
          'short' => $this->t('Short (~300–600 words)'),
          'medium' => $this->t('Medium (~600–1,200 words)'),
          'long' => $this->t('Long (1,200+ words)'),
        ],
        '#default_value' => 'medium',
        '#parents' => ['apex_studio_length'],
        '#access' => $profile->bodyField !== NULL,
        '#description' => $this->t('Applies to the main body. Other fields auto-fit their own limits.'),
      ],
      'fill_images' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Fill empty image fields with placeholder images'),
        '#parents' => ['apex_studio_fill_images'],
        '#default_value' => FALSE,
        '#description' => $this->t('Off by default. When on, any image field left empty is filled with a placeholder on save.'),
      ],
      'skip' => $this->buildSkipFields($profile->bundle),
      'generate' => [
        '#type' => 'submit',
        '#button_type' => 'primary',
        '#value' => $this->t('✨ Generate content'),
        '#limit_validation_errors' => [],
        '#submit' => [[self::class, 'keepStoredValues']],
        '#ajax' => [
          'callback' => [self::class, 'generateAjax'],
          'progress' => [
            'type' => 'throbber',
            'message' => $this->t('Generating a draft…'),
          ],
        ],
        '#attributes' => ['class' => ['apex-builder-studio__generate']],
      ],
      'preview' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['apex-builder-studio__preview']],
      ],
    ];
  }

  /**
   * Builds the "Skip fields" group: a checkbox per AI-fillable field, by kind.
   *
   * @param string $bundle
   *   The node bundle machine name.
   *
   * @return array<string, mixed>
   *   The details render array, or an empty array when nothing is fillable.
   */
  private function buildSkipFields(string $bundle): array {
    $fields = $this->generatableFields->fields($bundle);
    if ($fields === []) {
      return [];
    }

    $group = [
      '#type' => 'details',
      '#title' => $this->t('Skip fields — the AI will not touch anything you check'),
      '#open' => FALSE,
      '#weight' => -1,
      '#attributes' => ['class' => ['apex-builder-studio__skip']],
    ];

    $byKind = [];
    foreach ($fields as $field) {
      $byKind[$field->kind->value][$field->name] = $field;
    }

    // Keys are enum values (typed strings); a key-type guard is dead code.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($byKind as $kindValue => $kindFields) {
      $section = [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-builder-studio__skip-group']],
        'heading' => [
          '#type' => 'html_tag',
          '#tag' => 'h5',
          '#attributes' => ['class' => ['apex-builder-studio__skip-heading']],
          '#value' => $this->kindLabel(GeneratableFieldKind::from($kindValue)),
        ],
      ];
      foreach ($kindFields as $name => $field) {
        $section['field_' . $name] = [
          '#type' => 'checkbox',
          '#title' => $field->label,
          '#parents' => ['apex_studio_skip', $name],
          '#default_value' => FALSE,
        ];
      }
      $group[$kindValue] = $section;
    }

    return $group;
  }

  /**
   * The human heading for a generatable-field kind.
   *
   * @param \Drupal\apex_builder_assist\GeneratableFieldKind $kind
   *   The field kind.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The heading.
   */
  private function kindLabel(GeneratableFieldKind $kind): TranslatableMarkup {
    return match ($kind) {
      GeneratableFieldKind::Prose => $this->t('Text fields'),
      GeneratableFieldKind::Taxonomy => $this->t('Taxonomy'),
      GeneratableFieldKind::Image => $this->t('Images'),
      GeneratableFieldKind::Title => $this->t('Title'),
    };
  }

  /**
   * Adds a small "AI Improve" button to one field.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param string $field
   *   The field machine name.
   */
  private function addImproveButton(array &$form, string $field): void {
    $form[$field]['apex_builder_improve'] = [
      '#type' => 'submit',
      '#value' => $this->t('✨ AI Improve'),
      '#name' => 'apex_improve__' . $field,
      '#limit_validation_errors' => [],
      '#submit' => [[self::class, 'keepStoredValues']],
      '#apex_improve_field' => $field,
      '#weight' => 100,
      '#ajax' => [
        'callback' => [self::class, 'improveAjax'],
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('Improving…'),
        ],
      ],
      // button--small is Drupal's own size modifier; the admin theme styles it.
      '#attributes' => ['class' => ['apex-builder-assist__button', 'button--small']],
    ];
  }

  /**
   * Submit handler: leaves the node as it was loaded.
   *
   * With an empty #submit the button runs the form's own handler, without
   * values. For a page with translations, Content Translation then sets the
   * form's node to unpublished, without an author. A cached form keeps that
   * node: the next click that rebuilds the form would show both, and Save would
   * store them.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function keepStoredValues(array &$form, FormStateInterface $form_state): void {}

  /**
   * Ajax callback: draft every field of the content type from the brief.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   Fill commands for each generated field, or an error message.
   */
  public static function generateAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    // Defense in depth: the triggering element only exists once the form-build
    // permission gate passes, but re-assert it here so the static callback is
    // never reachable without the permission.
    if (!\Drupal::currentUser()->hasPermission('use apex builder ai assist')) {
      throw new AccessDeniedHttpException();
    }
    $response = new AjaxResponse();

    $node = self::formNode($form_state);
    if (!$node instanceof NodeInterface) {
      return $response;
    }
    $input = $form_state->getUserInput();
    $bundle = $node->bundle();

    /** @var \Drupal\apex_builder_assist\Service\Assist\AssistProfileProviderInterface $profiles */
    $profiles = \Drupal::service('apex_builder_assist.profile_provider');
    $profile = $profiles->getProfile($bundle);
    if ($profile === NULL) {
      return $response;
    }

    $excluded = self::excludedFields($input);
    $titleValue = self::inputValue($input, ['title', 0, 'value']);
    $request = new DocumentRequest(
      bundle: $bundle,
      brief: self::inputValue($input, ['apex_studio_brief']),
      tone: self::inputValue($input, ['apex_studio_tone']),
      title: $titleValue,
      fieldConstraints: self::constraints($profile, $node, self::inputValue($input, ['apex_studio_length'])),
      excludedFields: $excluded,
      generateTitle: $titleValue === '' && !in_array('title', $excluded, TRUE),
    );

    try {
      /** @var \Drupal\apex_builder_assist\Service\Assist\DocumentGeneratorInterface $generator */
      $generator = \Drupal::service('apex_builder_assist.document_generator');
      $fields = $generator->generate($request);
      $taxonomy = self::suggestTaxonomy($node, $request->brief, self::excludedFields($input));
      if ($fields === [] && $taxonomy === []) {
        $response->addCommand(new MessageCommand(
          (string) t('The AI returned no content. Try again or add more detail to the brief.'),
          NULL,
          ['type' => 'warning'],
        ));
        return $response;
      }

      $preview = [];
      // Keys are field machine names from a typed array<string, string>; a
      // key-type guard would be dead code that PHPStan then rejects.
      // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
      foreach ($fields as $name => $text) {
        $label = $node->getFieldDefinition($name)?->getLabel() ?? $name;
        $preview[$name] = ['label' => (string) $label, 'text' => $text];
      }
      $response->addCommand(new AssistPreviewCommand($preview, $taxonomy));
      // Announce the draft's arrival for assistive technology: the preview
      // appears without moving focus (WCAG 2.1 AA 4.1.3 Status Messages).
      $response->addCommand(new AnnounceCommand(
        (string) t('Draft ready. Review the generated content before applying.'),
      ));
    }
    catch (\Throwable $e) {
      AiErrorResponse::apply($response, $e, 'apex_builder_assist');
    }

    return $response;
  }

  /**
   * Ajax callback: improve one field's existing text.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The suggested text for the editor to review, or an error message.
   */
  public static function improveAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    if (!\Drupal::currentUser()->hasPermission('use apex builder ai assist')) {
      throw new AccessDeniedHttpException();
    }
    $response = new AjaxResponse();

    $trigger = $form_state->getTriggeringElement();
    $field = is_array($trigger) ? ($trigger['#apex_improve_field'] ?? NULL) : NULL;
    $node = self::formNode($form_state);
    if (!is_string($field) || !$node instanceof NodeInterface) {
      return $response;
    }

    $input = $form_state->getUserInput();
    // Respect the field's own length cap so Improve output validates on save,
    // matching the whole-document generate path (which caps limited fields).
    $maxChars = (int) ($node->getFieldDefinition($field)?->getSetting('max_length') ?? 0);
    $request = new AssistRequest(
      bundle: $node->bundle(),
      field: $field,
      operation: AssistOperation::Improve,
      title: self::inputValue($input, ['title', 0, 'value']),
      currentValue: self::inputValue($input, [$field, 0, 'value']),
      tone: self::inputValue($input, ['apex_studio_tone']),
      maxChars: max(0, $maxChars),
    );

    try {
      /** @var \Drupal\apex_builder_assist\Service\Assist\AssistServiceInterface $assist */
      $assist = \Drupal::service('apex_builder_assist.assist_service');
      $response->addCommand(new AssistFillCommand($field, $assist->assist($request)));
    }
    catch (\Throwable $e) {
      AiErrorResponse::apply($response, $e, 'apex_builder_assist');
    }

    return $response;
  }

  /**
   * Resolves the node entity from the form state.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The node, or NULL.
   */
  private static function formNode(FormStateInterface $form_state): ?NodeInterface {
    $formObject = $form_state->getFormObject();
    $node = $formObject instanceof EntityFormInterface ? $formObject->getEntity() : NULL;
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * Builds per-field length constraints for a document request.
   *
   * The primary body field gets the chosen word range; every other field with
   * a real character limit gets that as a hard cap.
   *
   * @param \Drupal\apex_builder_assist\Model\AssistProfile $profile
   *   The content type profile.
   * @param \Drupal\node\NodeInterface $node
   *   The node, for reading field definitions.
   * @param string $length
   *   The selected body-length preset.
   *
   * @return array<string, array{minWords?: int, maxWords?: int, maxChars?: int}>
   *   Per-field constraints keyed by field machine name.
   */
  private static function constraints(AssistProfile $profile, NodeInterface $node, string $length): array {
    [$minWords, $maxWords] = self::LENGTH_RANGES[$length] ?? self::LENGTH_RANGES['medium'];

    $constraints = [];
    foreach ($profile->assistableFields() as $name) {
      if ($name === $profile->bodyField) {
        $constraints[$name] = ['minWords' => $minWords, 'maxWords' => $maxWords];
        continue;
      }
      if (!$node->hasField($name)) {
        continue;
      }
      $maxLength = (int) ($node->getFieldDefinition($name)?->getSetting('max_length') ?? 0);
      if ($maxLength > 0) {
        $constraints[$name] = ['maxChars' => $maxLength];
      }
    }

    return $constraints;
  }

  /**
   * Suggests taxonomy terms for the node's non-excluded taxonomy fields.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string $brief
   *   The content brief.
   * @param list<string> $excluded
   *   Field machine names to skip.
   *
   * @return array<string, array{label: string, terms: list<array{id: int, name: string}>}>
   *   Suggested terms keyed by field machine name.
   */
  private static function suggestTaxonomy(NodeInterface $node, string $brief, array $excluded): array {
    try {
      /** @var \Drupal\apex_builder_assist\Service\Assist\TaxonomyTaggerInterface $tagger */
      $tagger = \Drupal::service('apex_builder_assist.taxonomy_tagger');
      // Pass the skip list so an excluded field is never created, not just
      // filtered from the preview after the fact.
      $tags = $tagger->tag($node->bundle(), $brief, $excluded);
    }
    catch (\Exception) {
      return [];
    }

    $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
    $out = [];
    // Keys are field machine names (a typed array); a guard is dead code here.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($tags as $field => $tids) {
      if (in_array($field, $excluded, TRUE)) {
        continue;
      }
      $terms = [];
      foreach ($storage->loadMultiple($tids) as $term) {
        $terms[] = ['id' => (int) $term->id(), 'name' => (string) $term->label()];
      }
      if ($terms === []) {
        continue;
      }
      $label = $node->getFieldDefinition($field)?->getLabel() ?? $field;
      $out[$field] = ['label' => (string) $label, 'terms' => $terms];
    }

    return $out;
  }

  /**
   * The field machine names the editor checked to skip.
   *
   * @param array<string, mixed> $input
   *   The raw user input.
   *
   * @return list<string>
   *   The excluded field machine names.
   */
  private static function excludedFields(array $input): array {
    $skip = $input['apex_studio_skip'] ?? NULL;
    if (!is_array($skip)) {
      return [];
    }

    $excluded = [];
    foreach ($skip as $name => $checked) {
      if (is_string($name) && !empty($checked)) {
        $excluded[] = $name;
      }
    }

    return $excluded;
  }

  /**
   * Reads a trimmed string from raw form input at a nested key path.
   *
   * @param array<string, mixed> $input
   *   The raw user input.
   * @param array<int, int|string> $keys
   *   The nested key path.
   *
   * @return string
   *   The value as a trimmed string, or '' when absent or non-string.
   */
  private static function inputValue(array $input, array $keys): string {
    $value = NestedArray::getValue($input, $keys);
    return is_string($value) ? trim($value) : '';
  }

}
