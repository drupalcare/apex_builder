# APEX Builder: Person

*The `apex_person` content type for [APEX
Builder](https://www.drupal.org/project/apex_builder): individual people,
aligned to APEX regions, schemes, and Schema.org `Person`.*

`apex_builder_person` provides a node type for a single human being: team
members, speakers, authors, staff, contributors, profiles. Reach for it whenever
you need a node that represents one person.

**Scope:** `apex_person` models **individuals only**. Its Schema.org type is
fixed to `Person`. Organizations, bands, ensembles, and team-of-people pages are
not modeled here. Use `apex_landing_page` for those.


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_person` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_person.yml`) that output
`Person` JSON-LD with:

- `description` ← `apex_meta_description`
- `email` ← `apex_person_email`
- `@id` ← node URL
- `image` ← `apex_social_image`
- `jobTitle` ← `apex_person_role`
- `name` ← title
- `sameAs` ← `apex_person_social`
- `telephone` ← `apex_person_phone`
- `url` ← node URL
- `worksFor` ← site name, site url

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/schema_metatag
drush en schema_person
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex`](https://www.drupal.org/project/apex): the parent design system, which
  ships `apex_builder`
- `link` (Drupal core): for the social-profile field

The `email` field type is provided by Drupal core, so no extra module is needed
for the contact-email field.


## Installation

```bash
composer require drupal/apex_builder
drush en apex_builder_person
```

Enabling `apex_builder_person` pulls in the parent `apex_builder` foundation and
the core `link` module automatically.


## Standalone by design

`apex_person` installs on its own and needs no other content-type module. It has
**no cross-type node references**. It is fully standalone. The only hard
dependency is the parent `apex:apex_builder` (plus the core modules its fields
need).

The relationship runs the other way: other content types can reference people.
Enable `apex_builder_person` alongside, say, `apex_builder_article`, and an
Author field that points at Person nodes appears on the article form
automatically. Nothing to configure. The reference attaches at runtime only when
both modules are enabled.


## Configuration

After enabling, the **Person** content type appears at `/admin/structure/types`.
Adjust the form and display at:

- **Form layout:** `/admin/structure/types/manage/apex_person/form-display`
- **Display:** `/admin/structure/types/manage/apex_person/display`


## Fields

**Shared (storage owned by the parent `apex_builder`, reused across every
type):**

| Field | Type | Multi | Notes |
|-------|------|-------|-------|
| `title` | Drupal core | no | Person's full name |
| `apex_summary` | string | no | Short bio for cards and listings |
| `apex_sections` | entity_reference_revisions → paragraph, multi | no | Optional paragraph sections shown after the body. Hidden on card, row and compact. Sites installed before this field existed get it from the `apex_builder_person_post_update_add_sections` update |
| `apex_featured_image` | image | no | Portrait |
| `apex_social_image` | image | no | OG / Twitter card only; hidden in the default display |
| `apex_body` | text_long | no | Full bio with rich text |
| `apex_category` | entity_reference (taxonomy) | no | Department, practice area or section this profile belongs to |
| `apex_tags` | entity_reference (taxonomy) | yes | Free tagging |

**Type-specific (storage owned by this module):**

| Field | Type | Multi | Notes |
|-------|------|-------|-------|
| `apex_person_role` | string (128) | no | Job title |
| `apex_person_email` | email | no | Public contact email |
| `apex_person_phone` | string (32) | no | Public contact phone |
| `apex_person_social` | link | yes | Profile links (LinkedIn, X, GitHub, …) |
| `apex_person_expertise` | string (128) | yes | Skills / specialties |
| `apex_person_pronouns` | string (32) | no | She/her, they/them, etc. |

Sharing the `apex_body`, `apex_featured_image`, `apex_summary`, `apex_tags`, and
`apex_social_image` storages with the other APEX Builder types means one
physical storage per field, one source of truth, and instances configured per
bundle.


## Programmatic creation

```php
use Drupal\node\Entity\Node;

$person = Node::create([
  'type' => 'apex_person',
  'title' => 'Alex Rivera',
  'apex_summary' => 'Senior Drupal developer focused on accessibility.',
  'apex_person_role' => 'Senior Drupal Developer',
  'apex_person_email' => 'alex@example.com',
  'apex_person_pronouns' => 'they/them',
  'apex_person_expertise' => ['Drupal', 'Accessibility', 'Performance'],
  'apex_person_social' => [
    ['uri' => 'https://github.com/alexrivera', 'title' => 'GitHub'],
    ['uri' => 'https://linkedin.com/in/alexrivera', 'title' => 'LinkedIn'],
  ],
]);
$person->save();
```


## Troubleshooting

**Social profile links show as plain URLs.** The default link formatter renders
each profile as a hyperlink with its optional display label. Platform-icon
formatting (deriving a LinkedIn / X / GitHub icon from the URL host) is not part
of this module.


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
