# APEX Builder: Resource

*A Resource content type (`apex_resource`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

Downloadable assets: whitepapers, ebooks, guides, templates, checklists,
toolkits, reports, video, podcasts, and webinar recordings. With Schema
Metatag each node emits Schema.org `Article` markup (see Schema.org below).

Every resource is open: a file attached here is public to anyone with its URL.
There is no "gated download" option, because nothing in this module could
enforce one.

The Resource module is free and licensed GPL-2.0-or-later, like APEX itself.


## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  suite (declared as `apex:apex_builder`)
- Drupal core `file`, `link`, and `taxonomy`: for the resource file, external
  URL, and taxonomy fields

The content type installs **standalone**. The parent suite and the core modules
above are the only hard dependencies.


## Optional enrichment

Cross-type reference fields are decoupled: they attach at runtime only when
their target module is also enabled.

- **Author**: enable
  [`apex_builder_person`](https://www.drupal.org/project/apex_builder) alongside
  this module and an *Author* field (`apex_author`, referencing `apex_person`)
  appears on the resource form automatically. Without it, the field simply stays
  absent.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_resource
```


## Bundled taxonomy

This module ships its own `apex_tx_audience` vocabulary: audience segments for
filtering the resource library (Beginners, Practitioners, Decision-makers,
Developers, and so on). The vocabulary is empty on install; editors curate terms
to match their content strategy.


## AI suitability

APEX Builder allows AI generation on the body and summary. **Author, file, URL,
and length must be human-authored**. The resource itself has to be a real,
human-created artifact (or the editor must verify a third-party source).
Misrepresenting authorship harms credibility.


## Fields

**Shared:**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_body` | text_long | Full description: what readers will learn |
| `apex_summary` | string | Short summary for library cards and SEO |
| `apex_sections` | entity_reference_revisions → paragraph, multi | Optional paragraph sections shown after the body. Hidden on card, row and compact. Sites installed before this field existed get it from the `apex_builder_resource_post_update_add_sections` update |
| `apex_featured_image` | image | Cover or hero |
| `apex_social_image` | image | Open Graph / Twitter card, 1200x630 |
| `apex_tags` | entity_reference → `apex_tx_tags` | Free-tagging terms |
| `apex_category` | entity_reference → `apex_tx_category` | Primary category |
| `apex_published_date` | datetime | When the resource was published |

**Type-specific (classification):**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_resource_type` | list_string (required) | whitepaper, ebook, guide, template, checklist, toolkit, report, video, podcast, webinar_recording, other |
| `apex_resource_format` | list_string | pdf, docx, xlsx, pptx, zip, video, audio, web |
| `apex_resource_length` | string (64) | Free-form length |

**Type-specific (file or URL):**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_resource_file` | file | The downloadable asset |
| `apex_resource_url` | link | Alternative for externally hosted resources |

**Type-specific (audience):**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_resource_audience` | entity_reference → `apex_tx_audience` (multi) | Audience segments |

The `apex_author` field (entity_reference → `apex_person`) attaches only when
`apex_builder_person` is also enabled. See *Optional enrichment* above.


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_article` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_resource.yml`) that output
`Article` JSON-LD with:

- `author` ← site name, site url
- `dateModified` ← `changed`
- `datePublished` ← `created`
- `description` ← `apex_meta_description`
- `headline` ← title
- `@id` ← node URL
- `image` ← `apex_social_image`
- `isAccessibleForFree` ← `True`
- `mainEntityOfPage` ← node URL
- `name` ← title
- `publisher` ← site name, site url

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

```bash
composer require drupal/schema_metatag
drush en schema_article
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Pathauto

`/resources/[node:title]`


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
