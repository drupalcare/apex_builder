# Icon sources for apex_builder

License: Apache License 2.0, copyright Google LLC (Material Symbols). The full text is in `LICENSE-material-symbols.txt` in this folder, copied unchanged from the same package version (https://cdn.jsdelivr.net/npm/@material-symbols/svg-500@0.47.6/LICENSE). drupal.org allows these icons as non-code assets distributed in aggregate, with provenance, license and source documented here (https://www.drupal.org/docs/develop/git/setting-up-git-for-drupal/drupal-git-usage-policies/policy-on-3rd-party-assets-on).

Google Material Symbols, Outlined. Official files only; never edit a path by hand.
The inline `<svg>` is built from these files by `apex-ct-icon.html.twig` (path data only).

- 12 files (calendar_month, schedule, person, location_on, call, mail, link, download, open_in_new, star, info, warning):
  byte copies of `themes/apex_theme/wysiwyg-icons/`. `scripts/check-ct-family.py` fails on any path-data difference.
- 6 files (sell, group, language, local_parking, fax, description): `@material-symbols/svg-400` 0.47.6, outlined,
  fetched 2026-10-21 from cdn.jsdelivr.net, width/height attributes removed, nothing else changed.
  Needs checking: the apex_theme files were not matched to a package weight/version (person.svg differs from
  svg-200..700 at 0.47.6), so the two groups may differ slightly in stroke weight.
- accessibility_new: copied 2026-10-21 from the official Google Material Symbols file in the fwc_apex theme
  (`images/icons/material/accessibility_new.svg`, sha256 in that theme's SOURCE.md); only the width/height attributes removed.
  The type submodules ship no icons of their own: this folder is the one home (`ApexBuilderCtHooks::icons()` reads only it).
- category, corporate_fare, handyman, arrow_forward, check: copied 2026-10-21 from the type submodules' own icons/ folders
  (case_study, service) so this folder is the one home. Needs checking: the case_study three came from the mockup, not a fresh
  Google fetch (see that submodule's SOURCE.md); arrow_forward and check are byte copies of apex_theme wysiwyg-icons.
  The submodule copies were deleted in P1c (service, case_study).
- star_fill: `@material-symbols/svg-400` 0.47.6, outlined, FILL 1 (`outlined/star-fill.svg`), fetched 2026-10-21 from
  cdn.jsdelivr.net, width/height attributes removed, nothing else changed. Used by the testimonial rating (filled star;
  `star.svg` is the outline star). Added by the testimonial package.
- expand_more, unfold_more, unfold_less: official Google Material Symbols, outlined, fetched 2026-10-21 by the faq mockup pass from
  fonts.gstatic.com/s/i/short-term/release/materialsymbolsoutlined/<name>/default/24px.svg (HTTP 200), path data unchanged, same
  attributes as arrow_forward.svg. Used by the FAQ accordion (apex_vl_faq_index svg_* options hold a copy of the markup;
  FaqShippedDisplayTest fails when that copy and these files differ). Added by the faq package.
