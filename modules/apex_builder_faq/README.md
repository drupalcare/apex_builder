# APEX Builder: FAQ

*FAQ item content type (`apex_faq`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

Use `apex_faq` for a knowledge base of question-and-answer pairs: one question
and one answer per node, grouped into topical sections. The listing view
(`apex_vl_faq`) lists FAQs as cards, rows or compact items (`/apex-faqs/card`,
`/row`, `/compact`). Where the `vvja` module is enabled, a second view
(`apex_vl_faq_index`, `/apex-faqs/all-questions`) lists them as a VVJA accordion. That
view installs only when `vvja` is already enabled; enable `vvja` first, or
re-import the view's config afterwards. Schema.org `FAQPage` markup is described
below.


## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  module (provides the shared field storages and admin-form layout)
- Core `node`, `taxonomy`, and `text`: the field types this content type uses

The type installs **standalone**. No other content-type module is required. It
has no cross-type node references.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_faq
```

Enabling the module installs the `apex_faq` node type, its fields, and its form
and view displays. Drupal auto-enables the parent `apex_builder`.


## Fields

**Shared (storage owned by the parent `apex_builder`):**

| Field | Type | Required | Notes |
|-------|------|----------|-------|
| `title` | core | yes | Node title (internal/admin label) |
| `apex_tags` | entity_reference → `apex_tx_tags`, multi | no | Free tags (auto-create) |

**Type-specific (storage owned by this module):**

| Field | Type | Required | Notes |
|-------|------|----------|-------|
| `apex_faq_question` | string_long | **yes** | The question |
| `apex_faq_answer` | text_long | **yes** | The answer |
| `apex_featured_image` | image | no | Optional image, alt text required. Shared across all APEX Builder content types |
| `apex_meta_description` | string_long | no | The sentence a search engine shows. Shared across all APEX Builder content types |
| `apex_short_title` | string (60) | no | Short title for cards, breadcrumbs and tabs. Shared across all APEX Builder content types |


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_qa_page` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_faq.yml`) that output
`FAQPage` JSON-LD with:

- `@id` ← node URL
- `mainEntity` ← `apex_faq_question`, `apex_faq_answer`

Google no longer shows FAQ rich results, so expect clearer meaning for
search engines and AI tools rather than a rich result.

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

```bash
composer require drupal/schema_metatag
drush en schema_qa_page
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Usage


### Programmatic creation

```php
use Drupal\node\Entity\Node;

$faq = Node::create([
  'type' => 'apex_faq',
  'title' => 'How do I reset my password?',
  'apex_faq_question' => 'How do I reset my password?',
  'apex_faq_answer' => [
    'value' => '<p>Visit the login page and choose "Reset password".</p>',
    'format' => 'basic_html',
  ],
]);
$faq->save();
```


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
