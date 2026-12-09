# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- `quote` view mode display and template (the embedded voice case_study shows): no title, no link, first paragraph only.
- Excerpt preprocess (first paragraph of the quote) for card, row and quote; company address for the full page.
- Full page is a quote spread: verdict line, figure with a sticky voice rail, family more-fields area, Topics and Share foot.
- Rating template `show_value` (visible "N out of 5").

### Changed
- Default display: title hidden, tags and `apex_share` shown, weights in reading order. Card, row, compact weights; compact shows the company.

_Pre-release alpha. Notable changes since the alpha tag will be listed here as work proceeds toward 1.0.0 final._

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for the v1.0 production-readiness gate.

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness covers tests, full PHPDoc, a security audit, a performance audit, and docs polish.
