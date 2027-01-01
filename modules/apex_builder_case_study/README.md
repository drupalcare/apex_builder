# APEX Builder: Case study

*Case study content type (`apex_case_study`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

A customer success story: client metadata, a challenge / approach / results
narrative, key metrics, services delivered, and an optional testimonial
reference. With Schema Metatag it emits Schema.org `Article` markup (see
Schema.org below).


## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex:apex_builder`: the APEX Builder parent (the only hard dependency)
- Drupal core `link` and `taxonomy`


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_case_study
```

This content type installs **standalone**. You do not need any other
content-type module to use it. Cross-type reference fields are decoupled and
attach at runtime only when their target module is also enabled (see [Optional
cross-type fields](#optional-cross-type-fields)).


## AI suitability

APEX Builder allows AI generation on the body, summary, challenge, approach, and
results: the narrative work AI can help draft. **Metrics, client name, client
URL, and the testimonial reference must be human-authored and fact-checked**,
because fabricated metrics or mis-attributed quotes carry legal and reputational
risk.


## Bundled taxonomy

This module ships its own `apex_tx_industry` vocabulary: industry segments for
filtering case studies (Healthcare, Financial services, Education,
Manufacturing, Retail, Nonprofit, Government, SaaS, and so on). The vocabulary
is empty on install; editors curate terms to match their client portfolio.


## Fields

Sections: the shared `apex_sections` paragraphs field is on the case study form and default display (after the type's own content, label hidden) and hidden on card, row and compact. Sites installed before it existed get it from `apex_builder_case_study_post_update_add_sections()`.

**Shared:**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_body` | text_long | High-level overview / executive summary |
| `apex_summary` | string | Short summary for cards and SEO |
| `apex_featured_image` | image | Hero image |
| `apex_social_image` | image | Open Graph / Twitter card, 1200x630 |
| `apex_tags` | entity_reference → `apex_tx_tags` | Free tagging |
| `apex_category` | entity_reference → `apex_tx_category` | Primary category |
| `apex_published_date` | datetime | Publication date |

**Type-specific (client):**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_case_study_client_name` | string (255) | Client organization name |
| `apex_case_study_client_logo` | image | Client logo |
| `apex_case_study_client_url` | link | Client website |
| `apex_case_study_industry` | entity_reference → `apex_tx_industry` (multi) | Industry segments |

**Type-specific (narrative):**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_case_study_challenge` | text_long | Problem statement |
| `apex_case_study_approach` | text_long | Methodology and decisions |
| `apex_case_study_results` | text_long | Outcomes narrative |
| `apex_case_study_metrics` | text_long | Key numbers as a bullet list |

**Type-specific (engagement):**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_case_study_duration` | string (128) | Engagement length |


## Optional cross-type fields

These reference fields attach to the node form **automatically** when the
matching content-type module is enabled alongside this one, as enrichment, never
a prerequisite:

| Field | Type | Appears when you also enable |
|-------|------|------------------------------|
| `apex_author` | entity_reference → `apex_person` | `apex_builder_person` |
| `apex_case_study_services` | entity_reference → `apex_service` (multi) | `apex_builder_service` |
| `apex_case_study_testimonial` | entity_reference → `apex_testimonial` | `apex_builder_testimonial` |

For example, enable `apex_builder_person` alongside this module and an Author
field appears on the case study form with no extra configuration.


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_article` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_case_study.yml`) that output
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

`/case-studies/[node:title]`


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
