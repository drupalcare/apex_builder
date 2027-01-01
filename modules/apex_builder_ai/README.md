# APEX Builder: AI

*Shared AI foundation for [APEX Builder](../../README.md).*

`apex_builder_ai` is the single place this suite talks to an AI provider. It
wraps `apex_ai_gateway` in a provider-agnostic gateway and exposes it to
`apex_builder_assist` and `apex_builder_compose`.

**It ships no user interface and is not useful on its own.** Enabling it alone
does nothing visible; it exists so that the two features above share one
provider abstraction, one JSON contract, and one place where a prompt leaves the
site. Composer installs it automatically with either of them.

**Bring your own key.** There is no metering, no license gate, and no hosted
service. Keys resolve through `apex_ai_gateway`, which reads them via the
contributed `key` module, so a key is never stored in this suite's configuration
and never appears in a config export.


## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex_builder:apex_builder`: the parent module
- `apex:apex_ai_gateway`: the provider layer, shipped inside the [APEX design
  system](https://www.drupal.org/project/apex)

`key` is needed at runtime for an API key to resolve, but it is deliberately
**not** a hard install dependency: the module installs without it and reports
its state through `hook_runtime_requirements()` instead, so a site can enable
the suite first and configure AI later.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_ai
```

Enabling `apex_builder_assist` or `apex_builder_compose` enables this module
automatically.


## Configuration

This module has no settings page of its own. The provider and its key are
configured once, in `apex_ai_gateway`:

- **Provider and key:** `/admin/config/apex/ai-settings`

Once that is set, the readiness report at `/admin/reports/status` shows an
**APEX Builder AI** row: *Ready* when the gateway can reach a configured
provider, and a link to the settings form when it cannot. That row is the
fastest way to answer "is AI actually working on this site?", and it is answered
by asking the gateway rather than by looking at whether config exists.


## Architecture

| Service | Interface | What it does |
|---------|-----------|--------------|
| `apex_builder_ai.gateway` | `AiGatewayInterface` | The only entry point. Sends a prompt, returns a parsed response or a typed error. |
| `apex_builder_ai.provider_selector` | `ProviderSelectorInterface` | Resolves which provider to use from `apex_ai_gateway.settings:ai_provider`. |
| `apex_builder_ai.json_response_parser` | `JsonResponseParserInterface` | Turns a model's reply into a validated array, or fails loudly. |

**The gateway is the sole choke point, and that is a security property rather
than a tidiness one.** Every prompt this suite sends and every response it
trusts passes through one class, so trust-boundary validation (output
sanitizing, JSON shape checking, error typing) happens in one place instead of
at each of the dozen call sites in Assist and Compose.

Consumers inject `AiGatewayInterface`. Nothing outside this module talks to
`apex_ai_gateway` directly.


## Errors

The gateway raises `AiGatewayException` rather than returning a partial result,
and `AiErrorResponse` carries the message a UI may safely show an editor. A
model that returns unparseable JSON is an error, not an empty result. A silently
empty response is indistinguishable from a model that had nothing to say, and
only one of those is a bug worth reporting.


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
