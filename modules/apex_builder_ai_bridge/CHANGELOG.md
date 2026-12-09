# Changelog

All notable changes to APEX Builder AI Bridge are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

_Pre-release alpha._

### Added

- Initial release. Exposes `apex_builder`'s content model to an AI agent as
  function-call tools over the contrib [AI module](https://www.drupal.org/project/ai),
  and routes `apex_builder_ai` through `drupal/ai` when a provider is
  configured there.
- Field-level assistance and landing-page composition tools, with the editor
  surface supplied by `ai_chatbot` when that module is installed.
- A config schema file that declares **no keys**, because the module stores
  nothing of its own. See the file's own comment for why it exists rather
  than being omitted.

### Notes

- `ai_agents`, `ai_assistant_api` and `ai_chatbot` are deliberately **not**
  dependencies: each adds only a surface, and requiring them would make a site
  take a module it did not ask for. The Kernel tests that exercise those
  surfaces skip, with the reason and the install command, when they are absent.
