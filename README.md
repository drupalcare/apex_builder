# APEX Builder

*AI-assisted content and landing-page generation for Drupal, built on the free
[APEX](https://www.drupal.org/project/apex) design system.*

- Documentation: [docs.flashwebcenter.com/apex-builder](https://docs.flashwebcenter.com/apex-builder)
- Live demo: [apex.flashwebcenter.com](https://apex.flashwebcenter.com/)

APEX Builder adds an AI layer on top of APEX: 12 pre-built content types, an
**AI Compose** page builder that assembles a landing page from a short
description, and **AI Assist**: field-level drafting right inside the node form.
It uses your own AI provider key (OpenAI or Claude); there is no metering and no
hosted service in between.

APEX Builder is free and licensed GPL-2.0-or-later, like APEX itself.


## Requirements

- Drupal 11.3+ or 12, PHP 8.3+

> **Drupal 12:** APEX Builder declares Drupal 12 support. It needs
> `field_group` and `paragraphs`. As of 2026-12-31 Paragraphs has no tagged
> Drupal 12 release and Field Group has only a beta (5.0.0-beta1), so a
> stable-only Composer install fails on Drupal 12.

- [`apex`](https://www.drupal.org/project/apex): the parent design system
- [`apex_ai_gateway`](https://www.drupal.org/project/apex): AI provider
  connectivity (OpenAI / Claude), used by the AI features
- [`field_group`](https://www.drupal.org/project/field_group): groups fields on
  the content-type forms and displays
- `paragraphs` (a contributed module): for the landing-page content type and AI
  Compose

**Recommended, not required:** the `apex_theme` theme. The content types render
on any theme with basic node display, but `apex_theme` supplies the design
tokens, regions, and components APEX Builder is designed around. (Themes cannot
be declared as module dependencies.)

**Optional, discovered at runtime:**

- [`paragraphs_bundles`](https://www.drupal.org/project/paragraphs_bundles): AI
  Compose assembles landing pages from whatever bundles are installed. With none
  installed, Compose has nothing to place.
- The `vvj*` Views renderers (accordion, carousel, slideshow, tabs, reveal…):
  Compose can embed them when they are present, and points you to the project
  page when they are not.


## Installation

The `drush` commands here need Drush 13. Without it, enable modules on the
Extend page and clear caches at Configuration > Development > Performance.

```bash
composer require drupal/apex_builder
drush en apex_builder
```

Then configure an AI provider key. APEX Builder talks to providers through
`apex_ai_gateway`, which stores credentials with the
[Key](https://www.drupal.org/project/key) module. Add your **OpenAI** or
**Anthropic (Claude)** key there. You are billed directly by the provider at
their rates; APEX Builder only orchestrates the prompts and applies the results
to Drupal.

APEX Builder uses the small-module pattern (like `paragraphs_bundles`): enable
only the pieces you need. Enabling `apex_builder` pulls in the shared
foundation; enable each content type and AI feature separately.


## Configuration

APEX Builder has no settings form of its own. After installing:

1. Add your AI provider key in the Key module, as described under
   Installation.
2. Grant the permissions at **People > Permissions**
   (`/admin/people/permissions`): *Use APEX Builder AI Compose* and *Use APEX
   Builder AI Assist* (both restricted, as they spend your AI budget), and
   *View APEX Builder content model* (read-only, for AI tools).
3. Enable the content-type and AI sub-modules you need.


## Content types

Twelve node types, each with view modes, curated fields, and Schema.org markup
through Schema Metatag,
aligned to APEX's regions and schemes:

| Module | Type | For |
|--------|------|-----|
| `apex_builder_article` | Article | Evergreen editorial: blog posts, news, long-form |
| `apex_builder_page` | Page | Static copy (Privacy, Terms, About); no paragraph composition |
| `apex_builder_landing_page` | Landing page | Paragraphs-driven marketing pages; the AI Compose target |
| `apex_builder_event` | Event | Conferences, webinars, workshops: any scheduled occurrence |
| `apex_builder_person` | Person | Individual people: team, speakers, authors |
| `apex_builder_case_study` | Case study | Customer success stories with metrics and narrative |
| `apex_builder_faq` | FAQ | One question/answer per node; Schema.org FAQPage through Schema Metatag |
| `apex_builder_resource` | Resource | Whitepapers, ebooks, guides: downloadable assets |
| `apex_builder_service` | Service | Consulting, training, hosting: anything an org offers |
| `apex_builder_location` | Location | Physical places: offices, stores, clinics |
| `apex_builder_announcement` | Announcement | Time-bound organizational news with priority/expiry |
| `apex_builder_testimonial` | Testimonial | Customer quotes; WebPage markup, never Review (AI writing is disabled here by design) |


## AI Compose

On a **Landing page** node form, the *AI Compose* panel lets you describe the
page you want, for example "pricing page with three tiers and a testimonial
section", and assembles a matching paragraph tree from the installed
`paragraphs_bundles` library. You review the drafted sections, regenerate any
single section, then build. Nothing is written to the node until you click
Build page or Add to existing page.

A new page, and a new translation, is saved as an unpublished draft. An existing
page gets a new revision and stays published or unpublished as it was. See
[AI Compose](modules/apex_builder_compose/README.md) for the full rules.

Compose validates every AI suggestion against what is actually installed:
unknown bundles and fields are dropped, nesting is bounded, and image slots are
filled with rotating placeholder media so the layout reads correctly before you
add real assets.


## AI Assist

On the other content types, the *AI Studio* panel sits under the title. Write
one brief, pick a tone and length, and Assist drafts every prose field of the
type at once. You review the draft and choose *Accept & fill* before any field
changes. Each assistable field also gets an *AI Improve* button for targeted
rewrites, which waits for *Accept & fill* in the same way.

Assist also:

- Suggests taxonomy terms for the node's tagging fields, and adds them to the
  ones already chosen. It reuses existing terms. For free-tagging fields it
  also creates new terms while it drafts, even if you discard the draft.
- Fills empty image fields with placeholder media.
- Lets you skip fields: check anything the AI should leave alone before you
  generate.


## Architecture

- `apex_builder`: shared foundation (helpers, admin-form layout, feature
  registration).
- `apex_builder_ai`: a provider-agnostic gateway over `apex_ai_gateway`; the one
  entry point every AI feature calls through. Not useful on its own.
- `apex_builder_compose`: AI Compose (landing pages).
- `apex_builder_ai_bridge`: an optional transport bridge that routes
  `apex_builder_ai` through the contrib AI module when a provider is configured
  there, and exposes the content model to an agent as tools.
- `apex_builder_assist`: AI Assist (field-level generation).
- `apex_builder_<type>`: one module per content type.

Sub-modules appear in the module list grouped under **APEX Builder**.


## Upgrading

- Rebuild caches after the update (`drush cr`). Until then, a site that uses
  Content Moderation refuses new AI Compose builds.
- The next build that needs a list makes a new View, named
  `apex_compose_<type>_<pattern>_<count>`, once for each combination. Existing
  pages keep their View. Changes made to an older `apex_cmp_` View are not
  copied to the new one.
- Custom code that implements `ComposeEngineInterface` must add
  `missingLists()`.


## Roadmap

Planned, not yet shipped: AI scheme generation from a brand description, SEO
metadata assistance, and integration with more of the `vvj*` renderers. These
are tracked in the issue queue; this README documents only what ships today.


## Accessibility & security

AI drafts are announced to assistive technology when they arrive, and AI output
is validated at every trust boundary before it becomes
content. Bundles and fields are allowlisted, link destinations are never taken
from the model, and text is stored through a filtered text format. Provider
errors surface as clean, actionable messages; raw provider detail goes only to
the log. AI calls are permission-gated and capped per user (core flood control),
so a single account cannot run up unbounded cost against your provider key.


## License

GPL-2.0-or-later. See [CHANGELOG.md](./CHANGELOG.md) for release history and
[SECURITY.md](./SECURITY.md) for the security-disclosure process.


## Maintainer

APEX Builder is maintained by Flash Web Center. Please file issues and feature
requests in the drupal.org project issue queue.
