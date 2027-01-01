# APEX Builder: Announcement

*The Announcement content type (`apex_announcement`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

Announcement is for time-bound organizational news: press releases, product
launches, urgent notices, and company updates. Each announcement carries a type,
a priority, and an optional expiry date so listings can surface what is current
and retire what is stale. For evergreen editorial content: blog posts, long-form
articles. Use `apex_builder_article` instead.

**Boundary rule:** *Article = durable editorial content. Announcement =
time-bound organizational news with priority and expiry behavior.* When in
doubt, choose Article.


## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  module (provides the shared fields and admin-form layout)
- Drupal core: `node`, `taxonomy`, `text`, `image`, `datetime`, `options`,
  `file`

This module installs standalone. No other content-type module is required.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_announcement
```

Enabling the module creates the `apex_announcement` node type with its view
modes and fields.


## Fields

Sections: the shared `apex_sections` paragraphs field is on the announcement form and default display (after the type's own content, label hidden) and hidden on card, row and compact. Sites installed before it existed get it from `apex_builder_announcement_post_update_add_sections()`.

**Shared** (provided by `apex_builder`): `apex_body`, `apex_summary`,
`apex_featured_image`, `apex_social_image`, `apex_tags`, `apex_category`,
`apex_published_date`.

**Type-specific:**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_announcement_type` | List (text) | press_release / product_launch / company_update / event_announcement / urgent_notice / other |
| `apex_announcement_priority` | List (text) | high / medium / low (default: medium) |
| `apex_announcement_expires` | Date | When the announcement becomes stale; drives a Views filter to hide it after the date |
| `apex_announcement_attachments` | File (multiple) | Press kit, logos, and supporting media |


## Optional cross-type fields

Announcement links to people and articles when those content types are also
installed. The fields attach at runtime and appear on the node form only when
their target module is enabled. Nothing to configure.

| Field | Type | Appears when |
|-------|------|--------------|
| `apex_author` | Reference → `apex_person` | `apex_builder_person` is enabled |
| `apex_announcement_contact` | Reference → `apex_person` | `apex_builder_person` is enabled |

Enable `apex_builder_person` alongside this module and the Author and Media
contact fields appear automatically. Enable `apex_builder_article` and a Related
article field appears for linking to evergreen coverage.


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_article` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_announcement.yml`) that output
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

`/news/[node:title]`


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
