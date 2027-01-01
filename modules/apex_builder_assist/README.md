# APEX Builder: AI Assist

*Field-level AI writing help for [APEX Builder](../../README.md).*

`apex_builder_assist` puts AI where the writing happens: in the field an editor
is already looking at. It adds a small control beside the generatable fields on
an APEX Builder node form, so an editor can draft a summary, tighten a body, or
propose tags without leaving the form or copying text into another tab.

**It assists a field. It does not build a page.** Composing a whole landing page
from a description is `apex_builder_compose`'s job, and the two are deliberately
separate: Assist appears on the eleven editorial content types, Compose appears
on `apex_landing_page`, and neither shows up where the other belongs.


## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex_builder:apex_builder`: the parent module
- `apex_builder:apex_builder_ai`: the gateway; all AI traffic goes through it
- Drupal core `node`


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_assist
```

Configure a provider and key first. See [APEX Builder
AI](../apex_builder_ai/README.md). Until one is configured the controls stay out
of the way rather than failing when clicked.


## Permissions

| Permission | Who should have it |
|------------|--------------------|
| `use apex builder ai assist` | Editors you trust to send content to an external AI provider |

The permission is marked `restrict access: true`, because granting it lets a
user send site content to a third-party API and spend your API budget. It is not
given to authenticated users by default and should not be.


## What it can generate

Coverage is defined per content type by `AssistProfileProvider`, so a field is
offered only where a generated value makes editorial sense. Across the eleven
supported types that includes the short summary, the body, the meta description,
and type-specific fields such as an FAQ's question and answer or a case study's
challenge, approach, results and metrics.

`apex_landing_page` is deliberately absent: its content is sections, and
sections are Compose's unit of work.

Two supporting services do work that is not text generation but belongs to the
same moment:

- **`apex_builder_assist.taxonomy_tagger`** proposes terms for `apex_tags`,
  reusing existing terms. For free-tagging fields it creates missing terms
  while it drafts, before the editor accepts. Accepting adds the terms to the
  ones already chosen; a single-choice list that has a value is left as it is.
- **`apex_builder_assist.placeholder_image_provider`** supplies a stand-in image
  so a draft can be previewed before anyone has chosen artwork.


## How it behaves in the form

The controls are added by a `form_node_form_alter` hook and answered over
Drupal's Ajax system with two commands, `apexBuilderAssistFill` and
`apexBuilderAssistPreview`.

**Nothing is written to a field until the editor accepts it.** "Generate
content" and "AI Improve" both show a preview; the editor reads it and chooses
"Accept & fill", or leaves it. An AI that
silently overwrote what someone had typed would be a data-loss bug, not a
feature, so the accept step is not a nicety.


## Configuration

There is no settings form. Behavior follows from three things already configured
elsewhere: the provider in `apex_ai_gateway`, the permission above, and which
fields the content type actually has.


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
