# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Full page redesigned (content types v2): lede, a ruled byline bar (author with portrait and role, category, date, reading time), hero, a sticky rail (Share, Topics) beside a 68ch prose column, then the family "more fields" section. The share bar is on in the default display (weight 7) and hidden in card, row and compact.
- Row display: category moved before the title so the DOM order matches the visual order.

### Added

- Shared `apex_sections` (Sections) paragraphs field on the article form (Content group, after the body) and default display (after the body, label hidden), hidden on card, row and compact. `apex_builder_article_post_update_add_sections()` adds it to existing sites; it changes no content and is safe to run twice.
- Views block displays `block_recent` (compact, 5, newest first) and `block_more` (card, 3, same category) on `apex_vl_article`, both excluding the current article, with optional block placements for `apex_theme` (`sidebar_second`, `content_below`).
- `hook_install()` switches the share bar on for articles in the default theme (additive; apex_builder does the same if apex_share is installed later).
- Preprocess: author portrait and role, comment fields moved after "more", and the `apex-article-page` body class when no second sidebar is placed.

_Pre-release alpha. Notable changes since the alpha tag will be listed here as work proceeds toward 1.0.0 final._

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for the v1.0 production-readiness gate.

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness covers tests, full PHPDoc, a security audit, a performance audit, and docs polish.
