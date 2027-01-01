# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.2] - 2027-01-01

### Fixed

- **AI Compose saves a new page as an unpublished draft.** "Build page" could
  publish AI text and placeholder images at once. The same now holds for a new
  translation and for pages made through the AI Bridge, also when the site's
  Content Moderation workflow starts in a published state. The other languages
  of a page do not change. An editor who may create pages but not publish them
  used to get a published page from Build; now someone who may publish has to do
  that, and the message says so.
- **AI Compose keeps the earlier version of a page.** Building or adding
  sections on an existing page now creates a new revision with a log message,
  and leaves the page published or unpublished as it was. With Content
  Moderation, an editor who may not publish gets a draft and the live page does
  not change. A page with translations also keeps its author and published
  state; Build used to reset both. Build now works on the stored version the
  editor opened, so no other button on the form can change them. When someone
  else has changed the page since, or deleted the draft, Build stops with a
  message.
- **The AI Compose and AI Assist buttons no longer reset the author and
  published state in an open form.** For a page with translations, a later Save
  could take it offline.
- **AI Compose stops with a message, and saves nothing, when it cannot keep
  these rules:** when the editor may not move the page to the draft state; when
  a new translation shares the published status of a live page; and when the
  languages of a page share one set of sections. In that last case "Build page"
  stops in every language, the original included. "Add to existing page" works
  in the original language only. It adds the sections to every language, and the
  message says so.
- **After a build, an editor who may not edit the new page is no longer sent to
  its edit form.** The AI Bridge also offers to edit or delete the draft only to
  an account that may do so.
- **AI Compose no longer deletes a View that another page shows.** Pages that
  ask for the same content type, pattern and count share one View, and changes
  a site builder made to that View are kept.
- **Two content types no longer share one View.** A site's own "event" type next
  to "apex_event" could show the wrong content. New lists use a View named
  `apex_compose_<type>_<pattern>_<count>`. Existing pages keep the View they
  use until they are built again. A rebuilt page gets a new View, without the
  changes a site builder made to the old `apex_cmp_*` one. The old View is not
  deleted.
- **AI Compose and the AI Bridge say when a list could not be made**, and name
  its View. The section was saved empty without a word. A disabled View now
  counts as one that cannot be used.
- **AI Assist adds suggested tags to the ones already chosen.** Accepting a
  draft replaced them in tags and select fields. A tag name with a comma or a
  quote now stays one tag.
- **"AI Improve" waits for the editor.** The suggested text is shown under the
  button, and the field changes only after "Accept & fill".

### For developers

- `ComposeEngineInterface` has a new required method, `missingLists()`. A class
  that implements the interface without it stops with a PHP fatal error.
- `ComposeEngineInterface::compose()` always saves a new page, and a new
  translation, unpublished, whatever status the caller sets. Custom code that
  wants a published page has to publish it after the call.
- `compose()` can throw `PageRefusedException` before it saves anything.

## [1.0.1] - 2026-12-31

### Changed

- Coding standards and JavaScript lint fixes, with no change in behavior.

### Removed

- `NoUpdateHooksBeforeReleaseTest`. It kept update functions out before the
  first release, and 1.0.0 is released.

## [1.0.0] - 2026-12-13

### Added

- **Schema.org through Schema Metatag.** Each type module ships
  `config/optional/metatag.metatag_defaults.node__apex_<type>.yml`, installed only
  when the matching `schema_*` submodule is enabled (before or after). Article,
  case study, resource and announcement map to `Article`; event, FAQ (`FAQPage`),
  location (`Place`), person and service to their own types; page, landing page
  and testimonial to `WebPage`. Testimonials never get `Review`. Each README's
  Schema.org section now lists what is emitted.

- **Content-type family v2 shared parts (S3 parent).** Three Twig partials, the
  one source for every type: `apex-ct-topics` (eyebrow "Topics" and one list of
  term chips), `apex-ct-more` (the F25 "more fields" section) and
  `apex-ct-share` (eyebrow "Share" and apex_share's bar). Family CSS for them in
  `css/apex-ct-family.css`.
- **Share on install (D7, D8).** `ShareEnabler` adds a bundle to the default
  theme's `share__content_types_list` and, only when the site has no platforms,
  sets LinkedIn, Facebook, X and Email plus copy link. Type modules call it from
  `hook_install`; `ApexBuilderShareHooks` does it for the installed sharing types
  when apex_share is installed later. Additive only.
- **Shared config.** Responsive image mode `apex_logo` (scale, never crop; six
  `apex_ri_logo_*` image styles) and the `quote` node view mode.
- `scripts/check-ct-family.py` fails on a color literal in module CSS (COL) and
  on a shared part written by hand in a type template (SHR); its V check now
  matches the `include()` form.

### Changed

- **Content-type family fix pass (FX1).** The four family templates
  (`node--apex-ct--{card,row,compact,full}`) now print `title_prefix`,
  `title_suffix` and `metadata`, so the contextual edit links and node metadata
  are back on every content type. `css/apex-ct-family.css` gives every APEX
  token a `var()` fallback (works without apex_theme) and carries the
  `prefers-reduced-motion` query PATCH 002 requires. The module description now
  says four view modes.
- **New dependency: `apex:apex_responsive_image`** (and through it
  `apex_layout` and `apex_width`). New config ships with the family: the
  `apex_square` image mode, the `apex_time_only` date format, and the new
  listing displays. The retired `apex_theme/node-view-modes` library is
  replaced by `apex_builder/ct-family`. After updating, run `drush cr`; an
  existing site does not get the new displays or the newly required module from
  `drush updb`, so rebuild it or run `scripts/install-view-modes.php`.
  Pre-release: no installed base is migrated by an update hook (owner to
  confirm).
- `scripts/check-ct-family.py` gained rules T (every family template prints
  `title_prefix`/`title_suffix`), V (the icon variable is `apex_ct_icons`) and
  Q (the family CSS carries the PATCH 002 media queries).

### Fixed

- **Listing category filter.** The exposed "Category" select on the listing
  Views offered every term of the shared `apex_tx_category` vocabulary, so a
  visitor could pick a category only other content types use and get no
  results. `ApexBuilderCategoryFilterHooks` now trims it, when the form is
  built, to the terms published nodes of the listing's bundles reference
  (access-checked; cached per node grants and the bundle list tags). No config
  or schema change.
- APEX cards inside a VVJB carousel item no longer collapse to 0px wide
  (`css/apex-ct-family.css`: `.vvjb-item > .apex-ct` gets a definite inline size;
  the card stays a size container for its own container queries).
- **Testimonial AI.** AI Assist offered to write `apex_testimonial_quote` and
  `apex_testimonial_subject`, against the type's documented promise. The profile
  is removed, so Assist never appears on testimonials.
- **Schema.org claims in READMEs and info files** described markup no code
  produced (Review ratings, Event subtypes, CreativeWork, LocalBusiness).
- **Announcement card shows its picture.** The card display printed the featured
  image nowhere (field hidden, template without a figure). The display now
  places `apex_featured_image` with the `apex_card` responsive mode and the card
  template prints it when set. Existing sites get the display change from
  `apex_builder_post_update_announcement_card_image()`; run `drush updb`.
- **Phone filter reset wins over the 14rem flex-basis.** In `apex-ct-family.css`
  the exposed-filter reset now matches the desktop rule's specificity, so filter
  fields are no longer 14rem tall on phones.

### Security

- **AI Compose stores rich text only in a format the editor may use.**
  `ComposeEngine` saved every composed text value as `basic_html`, whatever
  the composing account's text-format access and whatever the field's
  `allowed_formats`. It now picks `basic_html` when the account may use it and
  the field allows it, otherwise the first filtered format (by weight) that is
  both; an unrestricted format such as `full_html` is never chosen for AI copy.
  When a field allows no such format, Build and the `apex_compose_page` agent
  tool refuse **before anything is saved** and name the field. The agent tool
  checks first whether the account may use any filtered format at all
  (`ComposeEngineInterface::hasUsableTextFormat()`), so no AI credit is spent
  on a page that could never be stored. That check is best-effort: the
  fallback `plain_text` format is usable by every account, so it rarely fires;
  `compose()` still refuses a field with no usable format before anything is
  saved.
  `apex_builder_compose` now declares `drupal:filter`. After deploy, rebuild
  caches: the engine's constructor gained two services.
- **The `apex_compose_page` agent tool no longer returns raw error text.** A
  failed plan or compose used to pass the exception message to the model and
  the user, which could carry provider or database detail. It now answers with
  a fixed or categorized message, as the form does, and logs the detail.
- **AI Compose Build re-checks node access.** On top of the compose
  permission, Build now requires create access on the bundle for a new page,
  or update access for an existing one, since it saves the node.
- **No upload field accepts SVG, and every one caps its size.** The
  announcement attachments field and the case-study client logo allowed `svg`
  on `public://`, where an SVG's script runs on the site's own origin. `svg`
  is dropped from both, as in core's own file fields. All 27 file and image
  fields set `max_filesize` instead of falling through to the PHP limit:
  10 MB for images, 50 MB for announcement attachments (press-kit documents
  and short clips), 200 MB for the resource file (the type carries video,
  podcasts and webinar recordings). The PHP limit still applies when lower.
  Pinned by `UploadFieldSafetyDriftTest`, which also caps any field at 200 MB.

### Removed

- **The `apex_resource_gated` field.** It promised a form before download,
  delivered by an `apex_builder_form` sub-module that was never built, so it
  gated nothing while the file stayed public. Its storage, field, form and
  view display entries, README rows and demo-content value are gone; no
  gating feature replaces it. There is no update hook (pre-release; sites are
  rebuilt). Pinned by `GatedResourceRemovedDriftTest`.

### Upgrade notes

- The field changes above live in `config/optional`, which Drupal reads only
  when a module is installed. A site that already has these modules keeps the
  `svg` allowance, the missing size caps and the `apex_resource_gated` field
  until it is rebuilt; there is no update hook, per the pre-release rule.

### Fixed

- **High-contrast accessibility overrides now actually apply.** All three of
  this project's style sheets declared `@media (prefers-contrast: high)`, and
  `high` is not a value the feature has. The set is
  `no-preference | less | more | custom`. An invalid media query is computed as
  `not all`, so **none of those blocks had ever applied**. Corrected to `more`
  and pinned by `MediaFeatureValueDriftTest`; a companion
  `RequiredMediaQueryPresenceTest` fails if a style sheet ships without the
  overrides at all.

### Changed

- JavaScript is now formatted and linted under **Drupal core's own eslint
  configuration**, following the maintainer's ruling that a module targeting
  11.3+ follows core's requirements. `'use strict'` was removed from the two
  shipped behaviors, matching core's own JS; the change was verified
  semantics-preserving by comparing the parsed syntax tree before and after.
  No behavior changed.

### Added

- `views.view.apex_vl_tagged`: a contextual listing View with a block display,
  argued by the viewed node's `apex_tags` terms and excluding the node itself.
  One View serves the "items belonging to THIS page" shape on every content
  type; the ten per-type `apex_vl_*` Views each filter to one bundle and take
  no argument, so none of them can. A block whose argument source does not
  exist (no node in the route, or a node with no tags) renders **nothing**
  rather than the whole site, pinned by `TaggedListingViewTest`.

### Internal

_Not user-facing, listed because a CHANGELOG that silently omits a release's
verification work misrepresents what was done to the code._

- Every unit walked through **Stage 1 (build & live-proved)** and **Stage 2
  (tested)**.
- Four tests added for invariants that were **unpinned and found by mutation**,
  not by reading: the AI rate-limit ceiling could be raised to 999,999 with the
  suite still green; the "corrective" JSON retry was never asserted to differ
  from the first attempt; the parser's list guard was never reached by the test
  that appeared to cover it; and both `is_string()` guards on the AI→config
  trust boundary could be deleted without a failure.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for the v1.0 production-readiness gate.

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness covers tests, full PHPDoc, a security audit, a performance audit, and docs polish.
