<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Hook;

use Drupal\apex_builder_ai\AiErrorResponse;
use Drupal\apex_builder_compose\Exception\PageRefusedException;
use Drupal\apex_builder_compose\Exception\TextFormatRefusedException;
use Drupal\apex_builder_compose\PageRefusal;
use Drupal\apex_builder_compose\Service\Availability\AvailabilityPanelBuilderInterface;
use Drupal\apex_builder_compose\Service\Generate\ComposePlannerInterface;
use Drupal\content_moderation\ContentModerationState;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Ajax\InvokeCommand;
use Drupal\Core\Ajax\MessageCommand;
use Drupal\Core\Ajax\RedirectCommand;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Adds the AI Compose panel to landing-page node forms.
 *
 * One brief describes a whole page; the panel plans it with the AI, shows a
 * read-only preview the editor can reorder and prune, and — on Build — writes
 * the sections into the node's paragraph field. The (client-editable) spec
 * rides in a hidden field and is re-validated on Build, so the SpecValidator
 * stays the single trust boundary.
 */
final class ApexBuilderComposeHooks {

  use StringTranslationTrait;

  /**
   * The landing-page field the composed sections are written to.
   */
  private const HOST_FIELD = 'apex_sections';

  /**
   * Constructs an ApexBuilderComposeHooks.
   *
   * @param \Drupal\apex_builder_compose\Service\Generate\ComposePlannerInterface $planner
   *   Checks availability for the panel.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, for the compose permission check.
   * @param \Drupal\apex_builder_compose\Service\Availability\AvailabilityPanelBuilderInterface $availabilityPanel
   *   Builds the "what you can build" availability section.
   */
  public function __construct(
    private readonly ComposePlannerInterface $planner,
    private readonly AccountInterface $currentUser,
    private readonly AvailabilityPanelBuilderInterface $availabilityPanel,
  ) {}

  /**
   * Adds the AI Compose panel to node forms that have the sections field.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_node_form_alter')]
  public function nodeFormAlter(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser->hasPermission('use apex builder ai compose')) {
      return;
    }

    $node = self::formNode($form_state);
    // Keyed on the sections field, not a bundle name. Runs before the costlier
    // availability check so other node forms pay nothing.
    if (!$node instanceof NodeInterface || !$node->hasField(self::HOST_FIELD)) {
      return;
    }
    if (!$this->planner->isAvailable()) {
      return;
    }

    $this->addComposePanel($form);
    $form['#attached']['library'][] = 'apex_builder_compose/compose';
  }

  /**
   * Builds the collapsible AI Compose panel above the form.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   */
  private function addComposePanel(array &$form): void {
    $form['apex_compose'] = [
      '#type' => 'details',
      '#title' => $this->t('🪄 AI Compose'),
      '#open' => TRUE,
      '#weight' => -5,
      '#attributes' => ['class' => ['apex-builder-compose']],
      'brief' => [
        '#type' => 'textarea',
        '#title' => $this->t('Describe the page you want'),
        '#rows' => 5,
        '#parents' => ['apex_compose_brief'],
        '#placeholder' => $this->t('e.g. A landing page for a boutique coffee roaster called Ember & Oak: a hero with the name and a warm tagline, a short about section, a three-card grid of our signature roasts, and a closing call to action to visit the shop.'),
      ],
      'generate' => [
        '#type' => 'submit',
        '#button_type' => 'primary',
        '#value' => $this->t('🪄 Generate page'),
        '#limit_validation_errors' => [],
        '#submit' => [[self::class, 'keepStoredValues']],
        '#ajax' => [
          'callback' => [self::class, 'generateAjax'],
          'progress' => [
            'type' => 'throbber',
            'message' => $this->t('Composing your page…'),
          ],
        ],
        '#attributes' => ['class' => ['apex-builder-compose__generate']],
      ],
      // Carries the validated spec JSON between Generate and Build; the client
      // may reorder/remove sections in it before Build re-validates it.
      'spec' => [
        '#type' => 'hidden',
        '#parents' => ['apex_compose_spec'],
        '#attributes' => ['class' => ['apex-builder-compose__spec']],
      ],
      // The section index a Regenerate click targets; set by JS.
      'regen_index' => [
        '#type' => 'hidden',
        '#parents' => ['apex_compose_regen_index'],
        '#attributes' => ['class' => ['apex-builder-compose__regen-index']],
      ],
      // Hidden trigger the per-section Regenerate button clicks.
      'regenerate' => [
        '#type' => 'submit',
        '#value' => $this->t('Regenerate section'),
        '#name' => 'apex_compose_regenerate',
        '#limit_validation_errors' => [],
        '#submit' => [[self::class, 'keepStoredValues']],
        '#ajax' => [
          'callback' => [self::class, 'regenerateAjax'],
          'progress' => [
            'type' => 'throbber',
            'message' => $this->t('Rewriting the section…'),
          ],
        ],
        '#attributes' => [
          'class' => [
            'apex-builder-compose__regenerate',
            'apex-builder-compose__hidden-trigger',
          ],
        ],
      ],
      'preview' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-builder-compose__preview']],
      ],
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-builder-compose__actions']],
        'build' => [
          '#type' => 'submit',
          '#button_type' => 'primary',
          '#value' => $this->t('Build page'),
          '#name' => 'apex_compose_build',
          '#limit_validation_errors' => [],
          '#submit' => [[self::class, 'keepStoredValues']],
          '#ajax' => [
            'callback' => [self::class, 'buildAjax'],
            'progress' => [
              'type' => 'throbber',
              'message' => $this->t('Building…'),
            ],
          ],
          '#attributes' => ['class' => ['apex-builder-compose__build']],
        ],
        'append' => [
          '#type' => 'submit',
          '#value' => $this->t('Add to existing page'),
          '#name' => 'apex_compose_append',
          '#limit_validation_errors' => [],
          '#submit' => [[self::class, 'keepStoredValues']],
          '#ajax' => [
            'callback' => [self::class, 'buildAjax'],
            'progress' => [
              'type' => 'throbber',
              'message' => $this->t('Adding…'),
            ],
          ],
          '#attributes' => ['class' => ['apex-builder-compose__append']],
        ],
      ],
      'availability' => $this->availabilityPanel->build(),
    ];
  }

  /**
   * Ajax callback: plan the page and render the review preview.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The preview markup and the spec JSON, or an error message.
   */
  public static function generateAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    // Defense in depth: re-assert the permission the form-build gate checked.
    if (!\Drupal::currentUser()->hasPermission('use apex builder ai compose')) {
      throw new AccessDeniedHttpException();
    }
    $response = new AjaxResponse();

    $brief = self::inputValue($form_state->getUserInput(), ['apex_compose_brief']);
    if ($brief === '') {
      return $response->addCommand(new MessageCommand(
        (string) t('Describe the page you want, then generate.'),
        NULL,
        ['type' => 'warning'],
      ));
    }

    try {
      /** @var \Drupal\apex_builder_compose\Service\Generate\ComposePlannerInterface $planner */
      $planner = \Drupal::service('apex_builder_compose.compose_planner');
      $spec = $planner->plan($brief);

      /** @var \Drupal\apex_builder_compose\Service\Preview\PageSpecPreviewBuilderInterface $preview */
      $preview = \Drupal::service('apex_builder_compose.preview_builder');
      /** @var \Drupal\apex_builder_compose\Service\Generate\PageSpecEncoderInterface $encoder */
      $encoder = \Drupal::service('apex_builder_compose.page_spec_encoder');

      $response->addCommand(new InvokeCommand(
        '.apex-builder-compose__spec',
        'val',
        [json_encode($encoder->encode($spec))],
      ));
      $response->addCommand(new HtmlCommand(
        '.apex-builder-compose__preview',
        $preview->build($spec),
      ));
      // Announce for assistive technology: the preview fills in without moving
      // focus (WCAG 2.1 AA 4.1.3 Status Messages).
      $response->addCommand(new AnnounceCommand(
        (string) t('Page drafted. Review the sections below, then build.'),
      ));
    }
    catch (\Throwable $e) {
      AiErrorResponse::apply($response, $e, 'apex_builder_compose');
    }

    return $response;
  }

  /**
   * Ajax callback: rewrite one section's copy and refresh the preview.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The refreshed preview + updated spec, or an error message.
   */
  public static function regenerateAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    if (!\Drupal::currentUser()->hasPermission('use apex builder ai compose')) {
      throw new AccessDeniedHttpException();
    }
    $response = new AjaxResponse();

    $input = $form_state->getUserInput();
    $raw = json_decode(self::inputValue($input, ['apex_compose_spec']), TRUE);
    if (!is_array($raw)) {
      return $response;
    }
    $brief = self::inputValue($input, ['apex_compose_brief']);
    $index = (int) self::inputValue($input, ['apex_compose_regen_index']);

    try {
      /** @var \Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface $validator */
      $validator = \Drupal::service('apex_builder_compose.spec_validator');
      /** @var \Drupal\apex_builder_compose\Service\Generate\PageSpecEncoderInterface $encoder */
      $encoder = \Drupal::service('apex_builder_compose.page_spec_encoder');
      /** @var \Drupal\apex_builder_compose\Service\Generate\SectionRegeneratorInterface $regenerator */
      $regenerator = \Drupal::service('apex_builder_compose.section_regenerator');
      /** @var \Drupal\apex_builder_compose\Service\Preview\PageSpecPreviewBuilderInterface $preview */
      $preview = \Drupal::service('apex_builder_compose.preview_builder');

      $spec = $validator->validate($raw);
      if (!isset($spec->sections[$index])) {
        return $response;
      }

      $newFields = $regenerator->regenerate($brief, $spec->sections[$index]->bundle);
      $rawSpec = $encoder->encode($spec);
      if ($newFields !== []) {
        $rawSpec['sections'][$index]['fields'] = $newFields;
      }
      $updated = $validator->validate($rawSpec);

      $response->addCommand(new InvokeCommand(
        '.apex-builder-compose__spec',
        'val',
        [json_encode($encoder->encode($updated))],
      ));
      $response->addCommand(new HtmlCommand(
        '.apex-builder-compose__preview',
        $preview->build($updated),
      ));
      $response->addCommand(new AnnounceCommand(
        (string) t('Section rewritten. Review the updated preview.'),
      ));
    }
    catch (\Throwable $e) {
      AiErrorResponse::apply($response, $e, 'apex_builder_compose');
    }

    return $response;
  }

  /**
   * Submit handler: leaves the node as it was loaded.
   *
   * Without a handler of its own a button runs the form's, which copies the
   * submitted values to the node. These buttons submit none (they limit
   * validation), and Content Translation reads that as "not published" and "no
   * author" for a page with translations. A cached form keeps that node, and
   * the next click that rebuilds the form would show and save both.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function keepStoredValues(array &$form, FormStateInterface $form_state): void {}

  /**
   * Ajax callback: re-validate the spec and build it onto the node.
   *
   * @param array<string, mixed> $form
   *   The node form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   A redirect to the saved page, or an error message.
   */
  public static function buildAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    if (!\Drupal::currentUser()->hasPermission('use apex builder ai compose')) {
      throw new AccessDeniedHttpException();
    }
    $response = new AjaxResponse();

    $formNode = self::formNode($form_state);
    if (!$formNode instanceof NodeInterface) {
      return $response;
    }
    $input = $form_state->getUserInput();
    $node = self::pageToBuild($formNode, (int) self::inputValue($input, ['changed']));
    if ($node === NULL) {
      return $response->addCommand(new MessageCommand(
        (string) t('The page was not built: someone changed it after you opened it. Open the page again, then build it.'),
        NULL,
        ['type' => 'error'],
      ));
    }
    // Build saves the node, so re-assert node access as well: create access
    // on the bundle for a new page, update access for an existing one.
    $nodeAccess = $node->isNew()
      ? \Drupal::entityTypeManager()->getAccessControlHandler('node')
        ->createAccess($node->bundle())
      : $node->access('update');
    if (!$nodeAccess) {
      throw new AccessDeniedHttpException();
    }

    $title = self::inputValue($input, ['title', 0, 'value']);
    if ($title === '') {
      return $response->addCommand(new MessageCommand(
        (string) t('Add a title before building the page.'),
        NULL,
        ['type' => 'warning'],
      ));
    }

    $raw = json_decode(self::inputValue($input, ['apex_compose_spec']), TRUE);
    if (!is_array($raw)) {
      return $response->addCommand(new MessageCommand(
        (string) t('Generate a page before building.'),
        NULL,
        ['type' => 'warning'],
      ));
    }

    $trigger = $form_state->getTriggeringElement();
    $append = is_array($trigger) && ($trigger['#name'] ?? '') === 'apex_compose_append';

    try {
      /** @var \Drupal\apex_builder_compose\Service\Compose\SpecValidatorInterface $validator */
      $validator = \Drupal::service('apex_builder_compose.spec_validator');
      $spec = $validator->validate($raw);
      if ($spec->sections === []) {
        return $response->addCommand(new MessageCommand(
          (string) t('There are no sections to build.'),
          NULL,
          ['type' => 'warning'],
        ));
      }

      $node->setTitle($title);
      $isNewPage = $node->isNew();
      $isNewTranslation = $node->isNewTranslation();
      if (!$isNewPage) {
        self::keepEarlierVersion($node, $append);
      }
      /** @var \Drupal\apex_builder_compose\Service\Compose\ComposeEngineInterface $engine */
      $engine = \Drupal::service('apex_builder_compose.compose_engine');
      $engine->compose($spec, $node, $append);

      // Shown on the page the redirect below opens.
      if ($isNewPage || $isNewTranslation) {
        \Drupal::messenger()->addStatus(t('@saved @next', [
          '@saved' => $isNewPage
            ? t('The page was saved as an unpublished draft.')
            : t('The translation was saved as an unpublished draft. The other languages have not changed.'),
          '@next' => self::nextStep($node),
        ]));
      }
      elseif (!$node->isDefaultRevision()) {
        \Drupal::messenger()->addStatus(t('The changes were saved as a draft. The live page has not changed.'));
      }
      if ($append && self::sharesSections($node)) {
        \Drupal::messenger()->addStatus($node->isDefaultRevision()
          ? t('The new sections were added to every language of this page, because its languages share one set of sections.')
          : t('The languages of this page share one set of sections. When this draft is published, the new sections appear in every language.'));
      }
      $missing = $engine->missingLists();
      if ($missing !== []) {
        \Drupal::messenger()->addWarning(t('These lists could not be made, so their sections are empty: @lists. The View with the machine name in brackets may be disabled or may have lost its block display. Ask a site administrator to check it, or remove the sections.', [
          '@lists' => implode(', ', $missing),
        ]));
      }

      $response->addCommand(new RedirectCommand(
        self::pageToOpen($node)->toString(),
      ));
    }
    catch (TextFormatRefusedException $e) {
      // A permission gap, not a failure: retrying will not help, so say what
      // to ask for. Nothing was saved.
      $response->addCommand(new MessageCommand(
        (string) t('The page was not built: the "@field" field of the "@section" section allows no text format you may use. Ask a site administrator for access to one of the formats that field allows.', [
          '@field' => $e->field,
          '@section' => $e->bundle,
        ]),
        NULL,
        ['type' => 'error'],
      ));
    }
    catch (PageRefusedException $e) {
      // Nothing was saved, and trying again gives the same answer.
      $response->addCommand(new MessageCommand(
        (string) match ($e->reason) {
          PageRefusal::SharedSections => t('The page was not built: all languages of this page share one set of sections, so this would change every language. To add sections to all of them, open the page in its original language and use "Add to existing page". To build one language only, ask a site administrator to make the sections translatable.'),
          PageRefusal::SharedStatus => t('The page was not built: all languages of this page share one published status, so the translation cannot start as a draft while the page is live. Ask a site administrator to make the published status translatable.'),
          PageRefusal::NoDraft => t('The page was not built: you may not save it as a draft. Ask a site administrator for permission to do that.'),
        },
        NULL,
        ['type' => 'error'],
      ));
    }
    catch (\Throwable $e) {
      // Building is local work (validate + assemble paragraphs), not an AI
      // call, so show a build-specific message and keep the raw detail to the
      // log.
      $response->addCommand(new MessageCommand(
        (string) t('The page could not be built. Try generating it again.'),
        NULL,
        ['type' => 'error'],
      ));
      \Drupal::logger('apex_builder_compose')->error(
        'Compose build failed: @detail',
        ['@detail' => $e->getMessage()],
      );
    }

    return $response;
  }

  /**
   * Picks the node Build saves: the stored version, not the form's copy.
   *
   * The form's copy is not safe to save. A cached form keeps it from click to
   * click, and any button that runs the form's submit handler without values
   * makes Content Translation set it to unpublished, without an author. So an
   * existing page is loaded again, in the revision and language the editor
   * opened. Build puts the title, the sections and the revision data on it.
   *
   * @param \Drupal\node\NodeInterface $formNode
   *   The form's copy.
   * @param int $openedChanged
   *   When the page was last changed as the editor opened it, from the hidden
   *   field of core's node form. The form's copy may have a later time.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The page to build on, or NULL when it is not the version the editor
   *   opened: someone saved a newer one, or deleted the opened draft.
   */
  private static function pageToBuild(NodeInterface $formNode, int $openedChanged): ?NodeInterface {
    if ($formNode->isNew()) {
      return $formNode;
    }
    /** @var \Drupal\node\NodeStorageInterface $storage */
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $page = $storage->loadRevision($formNode->getLoadedRevisionId());
    if (!$page instanceof NodeInterface) {
      return NULL;
    }
    $isModerated = $page->hasField('moderation_state') && !$page->get('moderation_state')->isEmpty();

    // A build on an older version would undo what someone saved since, such as
    // taking the page offline. Core's Save refuses that too. Under Content
    // Moderation only this language counts: the others come from the live page.
    $newest = $isModerated
      ? $storage->getLatestTranslationAffectedRevisionId($page->id(), $formNode->language()->getId())
      : $storage->loadUnchanged($page->id())?->getRevisionId();
    if ($newest !== NULL && (int) $newest > (int) $page->getRevisionId()) {
      return NULL;
    }

    // Only the form has a translation that was never saved. The values the
    // languages share are not taken from it.
    foreach (array_keys($formNode->getTranslationLanguages()) as $langcode) {
      if (!$page->hasTranslation($langcode)) {
        $page->addTranslation($langcode, $formNode->getTranslation($langcode)->toArray());
      }
    }
    $page = $formNode->isDefaultTranslation()
      ? $page->getUntranslated()
      : $page->getTranslation($formNode->language()->getId());

    // Core loads the page again on every click until the form is cached, so the
    // form's copy can already be another version than the one the editor saw:
    // a later save, or the live page once the opened draft was deleted. Only
    // the time in the form tells. A missing time is refused as well.
    if (!$page->isNewTranslation() && (int) $page->getChangedTime() !== $openedChanged) {
      return NULL;
    }

    if ($isModerated) {
      // As Content Moderation prepares the edit form: a pending draft takes the
      // other languages from the live page, so publishing it later does not
      // bring back their old text.
      /** @var \Drupal\node\NodeInterface $page */
      $page = $storage->createRevision($page, FALSE);
      $page->setNewRevision(FALSE);
    }
    $page->isDefaultRevision($formNode->isDefaultRevision());

    // A new translation belongs to the current user, as core sets it.
    if ($page->isNewTranslation()
      && $page->get('uid')->getFieldDefinition()->isTranslatable()
      && (int) $page->getOwnerId() === 0) {
      $page->setOwnerId((int) \Drupal::currentUser()->id());
    }

    return $page;
  }

  /**
   * Whether a page has several languages that share one set of sections.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The page.
   *
   * @return bool
   *   TRUE when a change to the sections shows in every language.
   */
  private static function sharesSections(NodeInterface $node): bool {
    return count($node->getTranslationLanguages()) > 1
      && !$node->get(self::HOST_FIELD)->getFieldDefinition()->isTranslatable();
  }

  /**
   * Picks the page to open after a build: one the editor may see.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The saved page.
   *
   * @return \Drupal\Core\Url
   *   The edit form, else the page itself, else the front page.
   */
  private static function pageToOpen(NodeInterface $node): Url {
    return match (TRUE) {
      $node->access('update') => $node->toUrl('edit-form'),
      $node->access('view') => $node->toUrl(),
      default => Url::fromRoute('<front>'),
    };
  }

  /**
   * Tells the editor what to do with a new draft, as far as they may.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The saved draft.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The next step.
   */
  private static function nextStep(NodeInterface $node): TranslatableMarkup {
    if (!$node->access('update')) {
      return t('You may not edit it. Ask someone who may edit and publish it to finish it.');
    }

    return self::mayPublish($node)
      ? t('Review it, replace the placeholder images and links, then publish it.')
      : t('Review it and replace the placeholder images and links. Then ask someone who may publish it to do so.');
  }

  /**
   * Whether the current user may publish a page, as core's node form decides.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The saved page.
   *
   * @return bool
   *   TRUE when they may.
   */
  private static function mayPublish(NodeInterface $node): bool {
    if (!$node->hasField('moderation_state') || $node->get('moderation_state')->isEmpty()) {
      return $node->get('status')->access('edit');
    }

    /** @var \Drupal\content_moderation\StateTransitionValidationInterface $validation */
    $validation = \Drupal::service('content_moderation.state_transition_validation');
    foreach ($validation->getValidTransitions($node, \Drupal::currentUser()) as $transition) {
      $state = $transition->to();
      if ($state instanceof ContentModerationState && $state->isPublishedState()) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Keeps the version before the build as a revision that can be restored.
   *
   * An existing page also keeps its published state. A new page or a new
   * translation starts unpublished; ComposeEngine sees to that.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The stored page about to be composed and saved.
   * @param bool $append
   *   TRUE when sections are added, FALSE when they are replaced.
   */
  private static function keepEarlierVersion(NodeInterface $node, bool $append): void {
    $node->setNewRevision();
    $node->setRevisionUserId((int) \Drupal::currentUser()->id());
    $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $node->setRevisionLogMessage((string) ($append
      ? t('AI Compose added sections to the page.')
      : t('AI Compose replaced the sections of the page.')));
    if (!$node->isNewTranslation()) {
      self::keepAllowedState($node);
    }
  }

  /**
   * Saves as a draft when the editor may not keep a page's moderation state.
   *
   * Under Content Moderation an editor without the publish transition may
   * still edit a published page, but only into a pending draft. Core's form
   * enforces that; Build saves the node itself, so it has to ask as well.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The existing page about to be saved.
   *
   * @throws \Drupal\apex_builder_compose\Exception\PageRefusedException
   *   When they may not make a draft of it either.
   */
  private static function keepAllowedState(NodeInterface $node): void {
    $state = $node->hasField('moderation_state')
      ? $node->get('moderation_state')->value
      : NULL;
    if ($state === NULL) {
      return;
    }

    /** @var \Drupal\content_moderation\StateTransitionValidationInterface $validation */
    $validation = \Drupal::service('content_moderation.state_transition_validation');
    $allowed = [];
    foreach ($validation->getValidTransitions($node, \Drupal::currentUser()) as $transition) {
      $allowed[] = $transition->to()->id();
    }
    if (in_array($state, $allowed, TRUE)) {
      return;
    }
    if (!in_array('draft', $allowed, TRUE)) {
      throw new PageRefusedException(PageRefusal::NoDraft);
    }
    $node->set('moderation_state', 'draft');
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
