# APEX Builder: Service

*Service content type (`apex_service`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

Something the organization sells or offers: consulting, training, hosting,
design, development, support, audits, subscriptions. With Schema Metatag it
emits Schema.org `Service` markup (see Schema.org below).

Use **Service** for ongoing offerings (catalog items). Use **Event**
(`apex_event`) for scheduled occurrences with a fixed start and end.


## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  module (`apex:apex_builder`), which pulls in the `apex` design system
- Drupal core `link`: for the CTA field

That is the whole dependency list. The Service type installs standalone.

**Optional enrichment (discovered at runtime):** enable
[`apex_builder_person`](https://www.drupal.org/project/apex_builder) alongside
this module and a **Provider** field appears on the Service form automatically,
letting you attribute the service to a Person node. Without it, the type works
fine and the service is attributed to the organization as a whole. This is
optional, not a prerequisite. There is no "install X first."


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_service
```

Enabling `apex_builder_service` pulls in the shared `apex_builder` foundation.


## AI suitability

When AI Assist is available, generation is allowed on the body, summary, and
deliverables. **Pricing, currency, and CTA URL are human-authored**. Incorrect
financial information or a broken CTA harms conversion, so the AI never fills
those fields.


## Fields

**Shared:**

| Field | Type | Notes |
|-------|------|-------|
| `apex_body` | text_long | Full service description, methodology, what makes it different |
| `apex_summary` | string | Short summary for catalog cards and SEO |
| `apex_sections` | entity_reference_revisions → paragraph, multi | Optional paragraph sections shown after the deliverables. Hidden on card, row and compact. Sites installed before this field existed get it from the `apex_builder_service_post_update_add_sections` update |
| `apex_featured_image` | image | Hero illustrating the service |
| `apex_social_image` | image | Open Graph / Twitter card, 1200x630 |
| `apex_tags` | entity_reference | → taxonomy tags |
| `apex_category` | entity_reference | → taxonomy category |
| `apex_published_date` | datetime | When the service listing went live |

**Classification:**

| Field | Type | Notes |
|-------|------|-------|
| `apex_service_type` | list_string (required) | consulting, training, hosting, design, development, support, audit, subscription, other |
| `apex_service_audience` | string (255) | Who the service is for |
| `apex_service_duration` | string (128) | Free-form duration |

**Offering:**

| Field | Type | Notes |
|-------|------|-------|
| `apex_service_deliverables` | text_long | What the client receives |
| `apex_service_provider` | entity_reference (multi) | → `apex_person`; appears only when `apex_builder_person` is enabled |

**Pricing:**

| Field | Type | Notes |
|-------|------|-------|
| `apex_service_pricing_model` | list_string | fixed, hourly, monthly, annually, project, custom_quote, free |
| `apex_service_starting_price` | string (64) | Free-form |
| `apex_service_currency` | string (3) | ISO 4217 alpha |

**Call to action:**

| Field | Type | Notes |
|-------|------|-------|
| `apex_service_cta_label` | string (64) | Button label |
| `apex_service_cta_url` | link | Where the button points |


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_service` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_service.yml`) that output
`Service` JSON-LD with:

- `description` ← `apex_meta_description`
- `@id` ← node URL
- `image` ← `apex_social_image`
- `name` ← title

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

```bash
composer require drupal/schema_metatag
drush en schema_service
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Pathauto

`/services/[node:title]`


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
