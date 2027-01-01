# APEX Builder: Testimonial

*Testimonial content type (`apex_testimonial`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

A customer or client quote: social proof, review, endorsement. With Schema
Metatag it gets plain `WebPage` markup, never `Review` (see Schema.org below).

This content type installs standalone. It has no cross-type node references, so
there is nothing else to enable first. `drush en apex_builder_testimonial` (Drush 13, or the Extend page) gives
you a working type on its own.


## AI generation is disabled here by design

APEX Builder's AI Assist is disabled on the testimonial type. Testimonials are
attributed human statements, and AI-generated endorsements carry FTC fabrication
risk (publishing fake endorsements is unlawful in many jurisdictions). Every
field on this type is entered by an editor.


## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex_builder`: the parent suite (`apex:apex_builder`)
- `link` (Drupal core): for the company URL field

**Recommended, not required:** the `apex_theme` theme, which supplies the design
tokens, regions, and components the type is built around. Any theme with basic
node display works.


## Installation

```bash
composer require drupal/apex_builder
drush en apex_builder_testimonial
```


## Fields

**Shared:**

| Field | Type | Notes |
|-------|------|-------|
| `apex_featured_image` | image | Author photo (alt text required) |
| `apex_tags` | entity_reference | Free tagging |

**Type-specific:**

| Field | Type | Req | Notes |
|-------|------|-----|-------|
| `apex_testimonial_quote` | text_long | yes | The quote |
| `apex_testimonial_author_name` | string | yes | Who said it |
| `apex_testimonial_author_role` | string | no | Role / title |
| `apex_testimonial_company` | string | no | Author company |
| `apex_testimonial_company_url` | link | no | Author company URL |
| `apex_testimonial_subject` | string | no | What is being reviewed |
| `apex_testimonial_stars` | integer | no | Star rating (1–5) |
| `apex_testimonial_date` | datetime | no | Date given (date-only) |


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_web_page` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_testimonial.yml`) that output
`WebPage` JSON-LD with:

- `description` ← `apex_meta_description`
- `@id` ← node URL
- `inLanguage` ← `langcode`
- `isAccessibleForFree` ← `True`
- `publisher` ← site name, site url

Testimonials get `WebPage` markup only, never `Review`. Google does not
show review snippets for reviews a business publishes about itself, and
marking up your own testimonials as reviews can earn a manual action.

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

`/testimonials/[node:title]`


## Creating a testimonial programmatically

```php
use Drupal\node\Entity\Node;

$node = Node::create([
  'type' => 'apex_testimonial',
  'title' => 'Jane Doe — Acme Corp',
  'apex_testimonial_quote' => ['value' => 'APEX made our rebuild painless.'],
  'apex_testimonial_author_name' => 'Jane Doe',
  'apex_testimonial_author_role' => 'CTO',
  'apex_testimonial_company' => 'Acme Corp',
  'apex_testimonial_company_url' => ['uri' => 'https://example.com'],
  'apex_testimonial_subject' => 'APEX design system',
  'apex_testimonial_stars' => 5,
  'apex_testimonial_date' => '2026-07-01',
]);
$node->save();
```


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
