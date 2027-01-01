# APEX Builder: Location

*The Location content type (`apex_location`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

A physical place: office, store, branch, clinic, restaurant, venue, or campus.
With Schema Metatag it emits Schema.org `Place` markup carrying an embedded
`PostalAddress` and `GeoCoordinates`. Use it
for "Find us" and contact pages, multi-branch directories, and event venues. For
an organization profile, use the Landing page type (`apex_landing_page`)
instead.

The Location module is free and licensed GPL-2.0-or-later, like APEX Builder
itself.


## Requirements

- Drupal 11.3+, PHP 8.3+
- [`apex_builder`](https://www.drupal.org/project/apex_builder): the parent
  suite (provides the shared foundation this type builds on)
- `link` (Drupal core): for the website and map-URL fields

This content type installs **standalone**. It has no cross-type node reference
fields of its own, so there is nothing else you must enable first.

**Optional enrichment (discovered at runtime):** enable
[`apex_builder_event`](https://www.drupal.org/project/apex_builder) alongside
this module and an Event can point to a Location as its venue. The reference
field attaches automatically when both types are present, and stays absent when
they are not.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_location
```


## AI generation

APEX Builder's AI Assist can draft the descriptive prose (`apex_body`,
`apex_summary`), but **every factual field requires human authorship**:
addresses, phone/fax, email, geo coordinates, hours, accessibility notes,
parking, website, and map URL are left for an editor to fill and verify.
Incorrect physical-world facts mislead visitors, so the AI never touches them.


## Fields

Sections: the shared `apex_sections` paragraphs field is on the location form and default display (after the type's own content, label hidden) and hidden on card, row and compact. Sites installed before it existed get it from `apex_builder_location_post_update_add_sections()`.

**Shared**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_body` | text_long | Description, character, services |
| `apex_summary` | string | Short summary for listings and SEO |
| `apex_featured_image` | image | Photo of the location |
| `apex_category` | entity_reference (→ `apex_tx_category`) | Campus, service area or chapter this location belongs to |
| `apex_tags` | entity_reference (→ `apex_tx_tags`) | Free tagging |

**Address**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_location_address_street` | string (255) | Street address |
| `apex_location_address_city` | string (128) | City / locality |
| `apex_location_address_region` | string (128) | State, province |
| `apex_location_address_postal` | string (32) | ZIP / postcode |
| `apex_location_address_country` | string (2) | ISO 3166-1 alpha-2 |

The page shows the country's name from core's country list, never the code. A code the
list does not name (a user-assigned code such as `ZZ`) prints no country line; a site
names it with `hook_countries_alter()`.

**Contact**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_location_phone` | string (32) | Phone number |
| `apex_location_fax` | string (32) | Fax number |
| `apex_location_email` | email | Contact email |
| `apex_location_website` | link | Website |

**Geo and map**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_location_geo_lat` | decimal (-90 to 90) | Latitude |
| `apex_location_geo_lon` | decimal (-180 to 180) | Longitude |
| `apex_location_map_url` | link | Google Maps, OSM, etc. |

**Visit info**

| Field | Type | Purpose |
|-------|------|---------|
| `apex_location_hours` | text_long | Free-form opening hours |
| `apex_location_parking` | string (255) | Parking notes |
| `apex_location_accessibility` | string (255) | Accessibility notes |


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_place` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_location.yml`) that output
`Place` JSON-LD with:

- `address` ← `apex_location_address_street`, `apex_location_address_city`, `apex_location_address_region`, `apex_location_address_postal`, `apex_location_address_country`
- `description` ← `apex_meta_description`
- `geo` ← `apex_location_geo_lat`, `apex_location_geo_lon`
- `image` ← `apex_social_image`
- `name` ← title
- `telephone` ← `apex_location_phone`
- `url` ← node URL

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

```bash
composer require drupal/schema_metatag
drush en schema_place
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## URL pattern

`/locations/[node:title]`


## Creating a location programmatically

```php
$node = \Drupal\node\Entity\Node::create([
  'type' => 'apex_location',
  'title' => 'Downtown Office',
  'apex_location_address_street' => '123 Main St',
  'apex_location_address_city' => 'Portland',
  'apex_location_address_region' => 'OR',
  'apex_location_address_postal' => '97201',
  'apex_location_address_country' => 'US',
  'apex_location_phone' => '+1-503-555-0100',
  'apex_location_geo_lat' => 45.5152,
  'apex_location_geo_lon' => -122.6784,
]);
$node->save();
```


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
