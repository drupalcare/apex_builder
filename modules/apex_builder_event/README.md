# APEX Builder: Event

*Event content type (`apex_event`) for [APEX
Builder](https://www.drupal.org/project/apex_builder).*

A scheduled occurrence: conference, webinar, workshop, performance, meeting,
course, hackathon. With Schema Metatag it emits Schema.org `Event` markup (see
Schema.org below).


## Requirements

- Drupal 11.3+, PHP 8.3+
- `apex:apex_builder`: the APEX Builder parent
- Drupal core: `node`, `datetime`, `link`, `options`, `image`, `text`

This module installs **standalone**. It does not require any other content-type
module.


## Installation

`drush` needs Drush 13; without it, enable the module on the Extend page.

```bash
composer require drupal/apex_builder
drush en apex_builder_event
```


## Optional enrichment

Cross-type reference fields are decoupled: they attach at runtime only when
their target content-type module is also enabled. Install this module on its own
and it works; enable a companion module and the matching field appears on the
Event form automatically.

- Enable [`apex_builder_location`](https://www.drupal.org/project/apex_builder)
  alongside this module and a **Location** field (`apex_event_location`)
  appears, and it links an event to a physical venue.
- Enable [`apex_builder_person`](https://www.drupal.org/project/apex_builder)
  alongside this module and **Organizer** and **Speakers** fields
  (`apex_event_organizer`, `apex_event_speakers`) appear. They reference people
  for the event's organizers and performers.


## AI suitability

APEX Builder allows AI generation on body and summary, but **all date/time,
location, registration, and capacity fields require human authorship**.
Incorrect event facts harm attendees and create liability, so editors must
verify dates, venue, and registration manually.


## Fields

Sections: the shared `apex_sections` paragraphs field is on the event form and default display (after the type's own content, label hidden) and hidden on card, row and compact. Sites installed before it existed get it from `apex_builder_event_post_update_add_sections()`.

**Shared:**

- `apex_body` (text_long): agenda, audience, what attendees gain
- `apex_summary` (string): short summary for listings
- `apex_featured_image` (image): hero/banner
- `apex_social_image` (image): Open Graph / Twitter card, 1200x630
- `apex_tags` (entity_reference → apex_tx_tags)
- `apex_category` (entity_reference → apex_tx_category)
- `apex_published_date` (datetime): when the listing went live

**Classification:**

- `apex_event_type` (list_string, required): conference, webinar, workshop,
  seminar, meeting, course, hackathon, performance, festival, exhibition
- `apex_event_status` (list_string, required): scheduled, rescheduled,
  postponed, canceled, moved_online
- `apex_event_attendance_mode` (list_string, required): offline, online, mixed
  (hybrid)

**When:**

- `apex_event_start` (datetime, required)
- `apex_event_end` (datetime, required)
- `apex_event_timezone` (string 64): IANA TZ identifier; empty = site default

**Where:**

- `apex_event_location` (entity_reference → apex_location): physical venue;
  appears when `apex_builder_location` is enabled
- `apex_event_online_url` (link): virtual location

**People:**

- `apex_event_organizer` (entity_reference → apex_person, multi): shown when
  `apex_builder_person` is enabled
- `apex_event_speakers` (entity_reference → apex_person, multi): shown when
  `apex_builder_person` is enabled

**Registration and pricing:**

- `apex_event_register_url` (link)
- `apex_event_capacity` (integer): empty = unlimited
- `apex_event_price` (string 64): free-form ("Free", "50", "Pay what you wish")
- `apex_event_currency` (string 3): ISO 4217 alpha


## Schema.org

This module prints no structured data itself. When Schema Metatag's
`schema_event` submodule is enabled, it installs metatag defaults for this type
(`config/optional/metatag.metatag_defaults.node__apex_event.yml`) that output
`Event` JSON-LD with:

- `description` ← `apex_meta_description`
- `endDate` ← `apex_event_end`
- `@id` ← node URL
- `image` ← `apex_social_image`
- `location` ← `apex_event_location`
- `name` ← title
- `organizer` ← site name, site url
- `startDate` ← `apex_event_start`
- `url` ← node URL

Open Graph and X card tags are left to the site's own metatag defaults,
so this file needs only Metatag and one Schema Metatag submodule.

```bash
composer require drupal/schema_metatag
drush en schema_event
```

Enabled before or after this module, the defaults install either way. Edit
them under Configuration > Search and metadata > Metatag. A site that
already has defaults for this type keeps its own.

## Pathauto

`/events/[node:title]`


## License

GPL-2.0-or-later. Part of the free `apex_builder` module.
