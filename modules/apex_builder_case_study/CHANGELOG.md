# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Shared `apex_sections` (Sections) paragraphs field on the case study form and default display, hidden on card, row and compact. `apex_builder_case_study_post_update_add_sections()` adds it to existing sites; it changes no content and is safe to run twice.

### Changed
- Full page v2 (proof first): opening with client block and facts on the right, stacked 16:9 hero, results strip, numbered story chapters with a jump list, client voice in the testimonial `quote` mode, services as `row` items, Topics and Share foot, family "more fields" section.
- Client logo uses the `apex_logo` responsive mode (scaled, never cropped); client link adds `rel="noopener"`.
- Displays: `apex_share` is explicit in the full display and hidden in card, row and compact.
- Installing the module switches `apex_share` on for `apex_case_study` in the default theme.

_Pre-release alpha. Notable changes since the alpha tag will be listed here as work proceeds toward 1.0.0 final._

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for the v1.0 production-readiness gate.

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness covers tests, full PHPDoc, a security audit, a performance audit, and docs polish.
