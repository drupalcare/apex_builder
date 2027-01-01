# APEX Builder AI Bridge

*Optional transport bridge between [APEX Builder](../../README.md) and the
contrib [AI module](https://www.drupal.org/project/ai).*

The sibling of `apex_ai_bridge`, one seam over. It lets AI Compose and AI Assist
answer from `drupal/ai` instead of from `apex_ai_gateway`'s provider layer, **if
the site wants to.** It changes no file in `apex_builder_ai` or
`apex_ai_gateway`.


## Why this is a second module

**Because `apex_ai_bridge` cannot reach this seam.**
`apex_builder_ai.services.yml:12-13` injects `@apex_ai_gateway.provider.claude`
and `@apex_ai_gateway.provider.openai` **directly**, bypassing
`apex_ai_gateway.gateway` entirely. Decorating only the parent gateway would
hand color schemes to `drupal/ai` while Compose and Assist silently kept using
the APEX key: a setting the site owner changes and watches do nothing, with no
error to explain it.

It also cannot be folded into `apex_ai_bridge`: `apex` and `apex_builder` are
separate drupal.org projects, so a module inside `apex` structurally cannot
depend on `apex_builder_ai` (rule 24). And the two seams have different
interfaces: `generate()` there, `complete()` / `completeJson()` here. So this is
a second adapter, not a second registration of the first.

All five consumers reach it through one id, verified:
`apex_builder_compose.services.yml:57, :73` and
`apex_builder_assist.services.yml:21, :29, :52`.


## The three states

| Site has | What answers |
|---|---|
| `apex_builder_ai` only | `apex_builder_ai`'s own gateway |
| `+ ai + this module`, **no** provider configured | `apex_builder_ai`, through the decorator |
| `+ ai + this module`, provider configured | `drupal/ai` |

Asserted by `ApexBuilderAiBridgeStatesTest`, including the case where a provider
plugin exists but no default is set. That is the state that makes
`AiProviderPluginManager::getSetProvider()` index NULL, and the reason this
module resolves the default itself.


## What a site gets, depending on what it has installed

APEX has never required AI, and this module does not change that. There are
three states a site can be in, and it is worth being explicit about the middle
one because everything here lives in the third.

| Site has | Gets |
|---|---|
| No AI modules | Everything APEX does. Forms, color schemes, compose UI. |
| `apex_ai_gateway` / `apex_builder_ai` with their own API key | AI **inside the forms**: a color scheme from a description or an image, Assist on content fields, Compose from a brief. |
| The above **plus `drupal/ai` and this module** | All of that, plus the tools, agents and chat assistants described here. |

**The tools are a `drupal/ai` concept.** `FunctionCall` plugins, agents and
assistants all come from it, so a site running on APEX's own API key keeps every
AI feature it had and gains nothing from this module. That is by construction
rather than by oversight: the alternative would be a second tool system built on
APEX's own gateway, which is two implementations of one idea.


## Requirements

- Drupal 11.3+ or 12, PHP 8.3+
- `apex_builder:apex_builder_ai`: the module this decorates
- `ai:ai`: the contrib AI module

On Drupal 12 this module needs `drupal/ai` 1.6 or later, which declares
`^11.4 || ^12`; older `drupal/ai` releases are Drupal 11 only.

`ai_agents`, `ai_chatbot`, `apex_builder_assist` and `apex_builder_compose` are
**not** dependencies. Without them the affected tools remove themselves from the
registry (`module_dependencies` on the plugin attribute) and the chat surface
never appears. A site can take the read-only tools without any of them.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/ai
drush en apex_builder_ai_bridge
```

Use a stable `drupal/ai` release: 1.4 or later on Drupal 11, 1.6 or later on
Drupal 12.


## Configuration

None of its own. The provider and key are configured in `drupal/ai`; the APEX
key stays configured in `apex_ai_gateway` and remains the fallback.


## What it duplicates, and why that is pinned

Three facts live as `private const` on `apex_builder_ai`'s gateway and cannot be
read from outside it, so this module restates them:

| Fact | Divergence would cause |
|---|---|
| `JSON_INSTRUCTION`, `JSON_RETRY_INSTRUCTION` | Compose coaxing the model differently depending on which transport answered. Unattributable, because the prompt is in no log |
| `FLOOD_EVENT` | **The worst one.** A different event name gives each transport its *own* 60-call budget instead of sharing one, silently doubling the ceiling |
| `MAX_CALLS_PER_WINDOW`, `WINDOW_SECONDS` | The same cap, at the wrong number |

`ApexBuilderAiContractDriftTest` reads the originals by reflection and fails the
build when a copy diverges: rule 34 clause 4, *"the one copy you cannot delete
gets a drift test."* It is mutation-probed, so it is known to be able to go red.

**The rate limit is enforced here on purpose.** `AiGateway::complete()` opens
with a private `enforceRateLimit()`; routing past it would have removed the
per-user ceiling exactly when a new transport started spending. Registering the
*same* flood event means one budget across both paths, not one each. The cap is
**not** applied on the delegating path. The inner gateway enforces it there, and
double-registering one call would halve the ceiling.

The JSON parser is **not** duplicated: `apex_builder_ai.json_response_parser` is
a public service and is injected, so that fact keeps its single owner.


## What the AI can do with content

Installing this module registers seven tools with `drupal/ai`, an agent that
uses them, an assistant, and, where `ai_chatbot` is installed, a chat widget on
the node forms of APEX Builder content types.

**Every tool bridges to code apex_builder already had.** None contains content
logic of its own.


### Reading

| Tool | Answers with |
|---|---|
| `apex_describe_content_model` | The Builder content types and, per type, which fields are worth drafting. |
| `apex_describe_assist_profile` | One content type's drafting profile: the fields APEX Builder itself defines as draftable. Field names are specific to each type and cannot be guessed. |
| `apex_describe_bundle_schema` | One section bundle's fields as the compose engine understands them. |
| `apex_list_composable_sections` | Every paragraph section a landing page can be built from here. |
| `apex_check_compose_availability` | Which section modules are installed, and which are available but absent. |


### Writing, within limits decided deliberately

| Tool | Does |
|---|---|
| `apex_assist_field` | Drafts or improves one field's text and **returns it**. Saves nothing. |
| `apex_compose_page` | Builds a **new, unpublished** landing page from a brief. |

**`apex_compose_page` has three rules and none is configurable**, because
`ComposeEngine::compose()` saves a node and that is categorically larger than
anything else in these bridges:

1. **A new node, every time.** It never composes into an existing page, because
   that could replace sections a person built, and APEX records nothing about
   what those sections were.
1. **Unpublished, every time.** A published mistake is public immediately. The
   compose engine enforces it, also under a Content Moderation workflow that
   starts published. An account that may not save a draft is refused and nothing
   is saved. A list that cannot be made is named in the reply.
1. **Never appends**, which only means anything against an existing page.

Together those make undo trivial: delete the draft. Widening any of them needs a
real section history behind it first. Each rule is pinned by a test.

**`apex_assist_field` returns text and saves nothing**, matching
`AssistService::assist()` and the Assist button already on the form. The AI
produces; the person commits.


## The APEX Editor assistant

`config/optional` ships an `apex_editor` agent and assistant that install
themselves and run on `drupal/ai`'s `__default__` provider, whatever the site
already configured. They appear in the `ai_chatbot` block's assistant select
alongside any the site writes.

**Where the widget goes, and why not everywhere.** `apex_ai_bridge` places the
Designer on every APEX page, because appearance is a property of the whole site.
Writing is not: it happens on one form, about one piece of content, and
`apex_builder_assist` already put its Assist button exactly there. So
`EditorSurface` attaches to node add and edit forms instead, below the fields,
and only when four things hold: `ai_chatbot` is installed, the bundle has a
drafting profile, the user has `use apex builder ai assist`, and the assistant
exists.

The bundle check is asked of `apex_builder_assist` rather than kept as a list
here, so a content type added later gets the chat without anyone editing this
module. Landing pages are excluded by that same check: they are composed, not
written field by field.


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
