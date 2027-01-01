# APEX Builder: Page

*Static page content type (`apex_page`) for [APEX Builder](../../README.md).*

`apex_builder_page` provides the simplest content type in the APEX Builder kit:
a plain static page for content that does not need section composition. Use it
for Privacy Policies, Terms of Service, About copy, and other long-form static
content.

`apex_page` carries the shared Sections field (`apex_sections`), shown on the
full page only, so editors can add paragraph sections below the body when a
page needs them. For a page built entirely from sections (hero, content
bands, calls to action), use the `apex_builder_landing_page` module.


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_web_page` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_page.yml`) that output
`WebPage` JSON-LD with:

- `description` ← `apex_meta_description`
- `@id` ← node URL
- `inLanguage` ← `langcode`
- `isAccessibleForFree` ← `True`
- `publisher` ← site name, site url

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/schema_metatag
drush en schema_web_page
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex:apex_builder`: the parent module (provides shared field storage, view
  modes, and the `apex_tx_tags` vocabulary)
- Drupal core `node`, `text`, `image`, and `taxonomy` (pulled in via the parent)


## Installation

```bash
composer require drupal/apex_builder
drush en apex_builder_page
```

Enabling `apex_builder_page` also enables the parent `apex_builder` if it is not
already on. APEX Builder uses the small-module pattern: enable only the content
types you need.


## Dependencies

The only hard dependency is the parent `apex:apex_builder` (plus the core
modules its fields need).

**Cross-type references:** none. This type has no cross-type node references; it
is fully standalone. It installs and works on its own regardless of which other
APEX Builder content types are enabled.


## Configuration

After enabling, the `apex_page` content type appears at
`/admin/structure/types`. The form and view displays are pre-configured for
typical use; customize them at:

- **Form layout:** `/admin/structure/types/manage/apex_page/form-display`
- **Display:** `/admin/structure/types/manage/apex_page/display`


## Fields

The content type ships these fields (storage owned by the parent
`apex_builder`):

| Field | Type | Required | Notes |
|-------|------|----------|-------|
| `title` | Drupal core | yes | Standard node title |
| `apex_summary` | string (280) | no | Short summary; SEO description fallback |
| `apex_sections` | entity_reference_revisions → paragraph, multi | no | Optional paragraph sections shown after the body. Hidden on card, row and compact. Sites installed before this field existed get it from the `apex_builder_page_post_update_add_sections` update |
| `apex_featured_image` | image | no | Primary visual; SEO image fallback (alt text required) |
| `apex_body` | text_long | no | Main content with rich-text format |
| `apex_category` | entity_reference → `apex_tx_category` | no | Where the page sits on the site browse axis (single, curated) |
| `apex_tags` | entity_reference → `apex_tx_tags` | no, multi | Free tagging; editors may add new terms |
| `apex_social_image` | image | no | OG/Twitter card image; hidden in the default view display |


## Programmatic creation

```php
use Drupal\node\Entity\Node;

$page = Node::create([
  'type' => 'apex_page',
  'title' => 'Privacy Policy',
  'apex_summary' => 'How we handle your data.',
  'apex_body' => [
    'value' => '<p>Privacy policy content...</p>',
    'format' => 'basic_html',
  ],
]);
$page->save();
```


## Troubleshooting

**"Body field is empty" on save.** `apex_body` is intentionally optional. Fill
it before saving if you want body content to render.

**Featured image alt text required.** `apex_featured_image` requires alt text by
design (accessibility). For a decorative image, provide an empty alt explicitly
via the alt field. The field accepts an empty value when the editor confirms the
image is decorative.

**Sub-module appears as a separate row in the module list.** This is
intentional. Each content type ships as its own enable-able sub-module (the same
small-module pattern as `paragraphs_bundles`) so you install only the types you
need. All sub-modules are grouped under **APEX Builder** in the admin module
list.


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
