# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Notable changes since the alpha tag will be listed here as work proceeds toward 1.0.0 final._

### Added

- Shared `apex_sections` (Sections) paragraphs field on the person form (Profile group) and default display (after the body, label hidden), hidden on card, row and compact. `apex_builder_person_post_update_add_sections()` adds it to existing sites; it changes no content and is safe to run twice.

### Changed

- Profile links on the full page are labeled with the platform name (the editor's link title when set, else derived from the URL host, else the host), not the URL.
- Row and compact avatars use the family `.apex-ct__avatar` class; the type CSS only sets the size per view mode.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for the v1.0 production-readiness gate.

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness covers tests, full PHPDoc, a security audit, a performance audit, and docs polish.
