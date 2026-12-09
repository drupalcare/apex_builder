# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## v2 (2026-10-21)
- Full page: question strip (only when it differs from the title), answer beside a left rail (picture, Topics, Share, "All questions"), family "more fields".
- Card and row print a plain-text answer summary (140 / 180 characters); the card gets a "Read the answer" cue.
- FAQ index: deeplinks, Material state icons, "Open this question" link, hidden h2, and a "More questions" block display placed under FAQ pages.
- hook_install turns the share bar on for apex_faq.

## [Unreleased]
- FAQPage JSON-LD keeps the question and answer text as one string (no split on commas): `metatag_tags_alter` swaps `schema_qa_page_main_entity` to `FaqMainEntityTag`. Run `drush cr` after updating.

_Pre-release alpha. Notable changes since the alpha tag will be listed here as work proceeds toward 1.0.0 final._

### Added

- Optional view `apex_vl_faq_index` (`/apex-faqs/all-questions`): VVJA accordion of question and answer. Installs only where `vvja` is enabled (module dependency on the view).

### Changed

- `apex_featured_image` is no longer required on `apex_faq`. No display shows it (FAMILY F9), so editors are no longer forced to upload one. Existing sites keep the stored field setting until the field config is re-imported.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for the v1.0 production-readiness gate.

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness covers tests, full PHPDoc, a security audit, a performance audit, and docs polish.
