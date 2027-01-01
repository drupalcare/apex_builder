# APEX Builder: Article

*Article content type (`apex_article`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

Use `apex_article` for evergreen editorial content: blog posts, news articles,
long-form writing. For time-bound press releases and urgent organizational news,
use `apex_builder_announcement` instead.


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_article` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_article.yml`) that output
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

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/schema_metatag
drush en schema_article
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  module (provides the shared field storages and admin-form layout)
- Core `node`, `taxonomy`, `text`, `image`, `datetime`, and `options`: the field
  types this content type uses

The type installs **standalone**. No other content-type module is required.


## Installation

```bash
composer require drupal/apex_builder
drush en apex_builder_article
```

Enabling the module installs the `apex_article` node type, its fields, and its
form and view displays. Drupal auto-enables the parent `apex_builder`.

**Optional enrichment:** enable
[`apex_builder_person`](https://www.drupal.org/project/apex_builder) alongside
this module and an **Author** field (`apex_author`) appears on the article form
automatically, referencing Person nodes. Without Person installed, Article works
fully. The Author field is simply not attached.


## Fields

**Shared (storage owned by the parent `apex_builder`):**

| Field | Type | Required | Notes |
|-------|------|----------|-------|
| `title` | core | yes | Article headline |
| `apex_summary` | string (280) | no | Card/listing description, SEO description fallback |
| `apex_featured_image` | image | no | Hero image (alt text required) |
| `apex_social_image` | image | no | OG/Twitter card image |
| `apex_body` | text_long | **yes** | Article body |
| `apex_category` | entity_reference → `apex_tx_category` | no | Primary category |
| `apex_tags` | entity_reference → `apex_tx_tags`, multi | no | Free tags (auto-create) |
| `apex_published_date` | datetime | no | Editorial publish date (distinct from node creation) |
| `apex_sections` | entity_reference_revisions → paragraph, multi | no | Optional paragraph sections shown after the article body. Hidden on card, row and compact. Sites installed before this field existed get it from the `apex_builder_article_post_update_add_sections` update |
| `apex_author` | entity_reference → `apex_person` | no | Author: attaches only when `apex_builder_person` is enabled |

**Type-specific (storage owned by this module):**

| Field | Type | Required | Notes |
|-------|------|----------|-------|
| `apex_article_reading_time` | integer | no | Estimated reading time in minutes |


## Usage


### Programmatic creation

```php
use Drupal\node\Entity\Node;

$article = Node::create([
  'type' => 'apex_article',
  'title' => 'Building accessible Drupal forms',
  'apex_summary' => 'How APEX adds opt-in accessibility settings to form fields.',
  'apex_published_date' => '2026-04-25T10:00:00',
  'apex_body' => [
    'value' => '<p>Article content...</p>',
    'format' => 'basic_html',
  ],
  'apex_article_reading_time' => 5,
]);
$article->save();
```

To set the author, load an `apex_person` node and assign its ID to `apex_author`
(requires `apex_builder_person`):

```php
$author = \Drupal::entityTypeManager()
  ->getStorage('node')
  ->loadByProperties(['type' => 'apex_person', 'title' => 'Alex Rivera'])[0] ?? NULL;

$article->set('apex_author', $author?->id());
$article->save();
```


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
