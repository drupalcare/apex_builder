# APEX Builder: Landing page

*Paragraphs-driven Landing page content type (`apex_landing_page`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

A page where editors compose the entire layout from paragraph bundles. No body
field, no per-bundle field grid. The page is exactly the sections the editor
adds: hero, feature grid, testimonial, CTA strip, FAQ embed, image-and-text
split, video embed, three-up cards, or any other paragraph bundle installed on
the site.

Use **Landing page** for marketing pages, campaign pages, and bespoke
compositions. Use **Page** (`apex_page`) for simple text content, and the other
APEX Builder types (Article, Event, Service, etc.) for typed content with a
fixed schema.


## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  module (`apex:apex_builder`)
- `paragraphs`: the sections field is built on the
  [Paragraphs](https://www.drupal.org/project/paragraphs) field type
- `taxonomy` (Drupal core): for the Tags field

This content type installs **standalone**. It has no cross-type node references,
so nothing else in the APEX Builder suite needs to be enabled first. Enable it
on its own and the Landing page type is ready.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_landing_page
```

Enabling the module creates the `apex_landing_page` node type with its view
modes, fields, and form/display configuration.


## Bring your own bundles

The sections field deliberately accepts **any** paragraph bundle. Pair this
module with whichever bundle library you prefer:

- [`paragraphs_bundles`](https://www.drupal.org/project/paragraphs_bundles): a
  pre-built bundle collection
- Custom bundles you author in your own project
- Bundles from any other contrib module that ships paragraph types

The module has no opinion about which bundles exist; the editor sees whichever
ones are installed. With none installed, the sections field simply has nothing
to add.


## Why paragraphs

The other APEX Builder types are designed around a fixed Schema.org shape. An
Article has an author and a body, an Event has a start date and a venue. Landing
pages have none of that. They exist to be visually distinctive, and a
fixed-field bundle would only constrain editors. The paragraphs field type gives
full compositional freedom while still storing structured, query-able data per
section.


## Why no body field

A landing page should not have a body field "for paragraphs to also exist".
Editors would inevitably split content between body and sections, the rendering
order becomes ambiguous, and the page loses its visual coherence. Everything
goes through sections; the result is more consistent and easier to template.


## Fields

**Shared** (defined by the parent `apex_builder` module):

| Field | Type | For |
|-------|------|-----|
| `apex_summary` | string | SEO meta description / social card text |
| `apex_featured_image` | image | Hero / OG fallback (most pages compose the hero in a paragraph and leave this empty) |
| `apex_social_image` | image | Open Graph / Twitter card, 1200x630 |
| `apex_category` | entity_reference → `apex_tx_category` | Where the page sits on the site browse axis (single, curated) |
| `apex_tags` | entity_reference → `apex_tx_tags` | Optional tagging for related-page lists |

**Type-specific:**

| Field | Type | For |
|-------|------|-----|
| `apex_sections` | entity_reference_revisions → paragraph (multi) | The actual content of the page |


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_web_page` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_landing_page.yml`) that output
`WebPage` JSON-LD with:

- `description` ← `apex_meta_description`
- `@id` ← node URL
- `inLanguage` ← `langcode`
- `isAccessibleForFree` ← `True`
- `publisher` ← site name, site url

A landing page has no single natural type, so it is marked up as a plain
`WebPage`. Add a more specific type per page in the Metatag field if one fits.

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

```bash
composer require drupal/schema_metatag
drush en schema_web_page
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Pathauto

`/[node:title]` (no prefix; landing pages live at the site root). Editors can
override the path per page.


## Programmatic creation

```php
use Drupal\node\Entity\Node;

$node = Node::create([
  'type' => 'apex_landing_page',
  'title' => 'Spring campaign',
  'apex_summary' => 'Everything new this season.',
  // Add paragraph entities to apex_sections.
]);
$node->save();
```


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
