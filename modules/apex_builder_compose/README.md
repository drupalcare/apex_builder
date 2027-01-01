# APEX Builder: AI Compose

*AI landing-page composition for [APEX Builder](../../README.md).*

`apex_builder_compose` builds a landing page from a description. An editor
writes a brief: who the page is for, what it should say, what it should ask the
reader to do. Compose assembles it from the paragraph sections the site actually
has installed.

**It composes from your library, it does not invent markup.** Every section it
places is a real paragraph bundle already on the site, configured through the
same fields an editor would fill in by hand. The result is an ordinary node that
can be edited, reordered and deleted like any other. The only other thing
Compose creates is a View for a section that lists content (see below).


## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex_builder:apex_builder`: the parent module
- `apex_builder:apex_builder_ai`: the gateway; all AI traffic goes through it
- `paragraphs:paragraphs`
- Drupal core `node` and `filter`

The paragraph bundles Compose can place are **discovered at runtime** from
whatever is installed, so `paragraphs_bundles` and the `vvj*` renderer family
are supported but not required. A site with three bundles composes from three;
nothing needs configuring to add a fourth.


## Installation

The `drush` commands here need Drush 13. Without it, enable modules on the
Extend page and clear caches at Configuration > Development > Performance.

```bash
composer require drupal/apex_builder
drush en apex_builder_compose apex_builder_landing_page
```

Configure a provider and key first. See [APEX Builder
AI](../apex_builder_ai/README.md).

`apex_builder_landing_page` is not a hard dependency, but Compose appears on the
`apex_landing_page` form, so without it there is nowhere for the feature to show
up.


## Permissions

| Permission | Who should have it |
|------------|--------------------|
| `use apex builder ai compose` | Editors you trust to send content to an external AI provider |

Marked `restrict access: true`, for the same reason as Assist: it sends site
content to a third-party API and spends your API budget.


## How it works

| Stage | Service | What happens |
|-------|---------|--------------|
| Discover | `bundle_schema_registry`, `catalog_builder` | Read the paragraph bundles this site has and what fields each one takes. |
| Plan | `compose_planner`, `spec_generator` | Turn the brief into a page spec: an ordered list of sections and their content. |
| Validate | `spec_validator`, `view_spec_validator` | Reject a spec naming a bundle or field this site does not have, **before** anything is written. |
| Preview | `preview_builder` | Render the spec so the editor can read it before committing. |
| Build | `compose_engine`, `section_regenerator` | Create the paragraphs and attach them to `apex_sections`. |

**The validate stage is the one that matters most.** A model asked to build a
page will confidently name a section type that sounds plausible and does not
exist. Checking the spec against the site's real bundle schema turns that into a
clear failure instead of a half-built page with gaps in it, and it is why the
registry is read from the site rather than from a fixed list.

`availability_provider` and `availability_panel_builder` show the editor, up
front, which section kinds this site can actually produce. The answer to "why
didn't it make a testimonial band?" is visible before the brief is written
rather than inferred from the result.

**Rich text is stored in a format the editor may use.** For every text field in
the spec, Build picks `basic_html` when the composing account may use it and the
field allows it, otherwise the first filtered format, in text-format weight
order, that is both. A format with no HTML restriction at all (such as
`full_html`) is never chosen for composed copy. If a field allows no such
format, Build refuses before saving anything and names the field.

An account that may not use `basic_html` usually gets `plain_text`, the fallback
format every account may use. Plain text escapes HTML, so any formatting the AI
wrote (paragraph or emphasis tags) shows as literal tags. Grant that role
`basic_html` if its composed pages should keep formatting.

**Regeneration is per section.** `section_regenerator` replaces one section
without touching the rest, because rebuilding a whole page to fix its third band
would discard edits the editor had already made by hand.


## What Build saves

- A new page, and a new translation, is saved as an unpublished draft, also when
  a Content Moderation workflow starts in a published state.
- An existing page gets a new revision with a log message and stays published or
  unpublished as it was. With Content Moderation, an editor who may not publish
  gets a draft and the live page does not change.
- "Build page" replaces the sections. "Add to existing page" adds to them.
- Only the title is taken from the form. Save other edits before you build.

Compose stops with a message, and saves nothing, when:

- the editor may not move the page to the draft state;
- all languages of the page share its sections. "Add to existing page" still
  works in the original language, and adds the sections to every language;
- someone else changed the page, or deleted the draft, after you opened it;
- the page is a new translation of a published page and all languages share the
  published status.


## Lists of content

A section that lists content shows a View named
`apex_compose_<type>_<pattern>_<count>`. Pages that ask for the same content
type, pattern and count share that View. Compose never changes or deletes a View
that exists, so your changes to it are kept. When a list cannot be made, for
example because the View is disabled or has lost its block display, the section
is saved empty and a warning names the list.

The Views are site configuration. Export them before you deploy with a
configuration import, or the import removes them.


## Upgrading

- Rebuild caches after the update (`drush cr`). Until then, a site that uses
  Content Moderation refuses new builds.
- The next build that needs a list makes a new `apex_compose_` View. Existing
  pages keep their View.
- Custom code that implements `ComposeEngineInterface` must add
  `missingLists()`.


## Configuration

No settings form. Behavior follows from the provider configured in
`apex_ai_gateway`, the permission above, and which paragraph bundles are
installed.


## Uninstalling

Composed pages survive. The sections are ordinary paragraphs on an ordinary
node, so uninstalling Compose removes the ability to generate new pages and
changes nothing about the pages already built.


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
