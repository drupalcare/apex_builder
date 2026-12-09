# Contributing to APEX Builder

Patches welcome through the drupal.org issue queue. This file covers what is
specific to **this project**; it does not restate Drupal's general coding
standards, which apply here unchanged.

APEX Builder is a parent module plus **16 sub-modules**: 12 content types and
the AI trio (`apex_builder_ai`, `apex_builder_assist`, `apex_builder_compose`),
with `apex_builder_ai_bridge` exposing the tooling. It sits on the free
[APEX](https://www.drupal.org/project/apex) design system and uses **your own
provider key**. There is no metering and no hosted service in between.

## The one thing that catches people out: the AI boundary

**Every provider call goes through the gateway, `apex_builder_ai.request`.
Nothing else may talk to a provider.**

That boundary currently holds, and it was measured rather than assumed:
scanning all 16 sub-modules for direct references to a provider SDK or the
`ai.*` services found **zero**. One choke point is what makes it possible to
reason at all about cost, key handling, error surfacing and prompt-injection
defense. Thirteen scattered call sites would make each of those thirteen
separate arguments.

So if you need a model:

1. **Inject the gateway.** Do not add a vendor SDK to `composer.json`, and do
   not call `\Drupal::service('ai.…')` from a content sub-module.
2. **Treat model output as untrusted input.** It is a remote string that a
   stranger's prompt may have influenced. Sanitize before it reaches markup,
   an `href`, a config value or a shell.
3. **Never read, log or echo the provider key.** It is wired through the Key
   module's **file** provider precisely so the value never enters config, a
   config export, or a git history. Refer to it by its identifier.

## AI Compose has a three-part contract, and it is not negotiable

Measured live during the Stage 1 walk, on a real site with all 26 paragraph
bundles installed:

| rule | how it was proved |
|---|---|
| a new node every time | two composes → nid **183**, nid **184** |
| unpublished every time | both `published=false` |
| never appends | nid 183 fingerprinted before/after a second compose: title, section count, changed timestamp **and `vid: 200`** all identical |

**The revision id matters most.** Appending means
saving, and saving creates a revision; an unchanged `vid` rules out a silent
touch that a title-and-count check would miss. If you change the compose path,
that is the check to re-run, not "does it still produce a page".

A refusal must also refuse *completely*: when no section modules are installed,
compose declines and creates **no node at all** (25 before, 25 after). A
half-write is worse than a clean refusal.

## Reuse before you build

Before adding any component, template or service that renders a UI pattern,
read `docs/architecture/APEX-SUITE-CAPABILITIES.md` in the APEX repository.
The suite already ships 26 `paragraphs_bundles` bundles and 10 VVJ display
formats. This project has already paid for ignoring that once: **45 duplicated
components across twelve sub-themes, with every gate green**, because every
gate measures a tree against itself and none asks whether the thing already
exists elsewhere.

The same applies one level up: if Drupal core does the job, use core.

## Local checks

```
composer phpcs      # Drupal + DrupalPractice, this project's ruleset
composer phpstan    # level 6
```

Both configs ship in this package (`phpcs.xml`, `phpstan.neon`) so they run the
same way here, in CI, and on a checkout that has never seen the APEX harness.

**Two traps worth knowing before you trust a green result**, both of which have
produced false confidence in this codebase:

- **A PHPCS run that scanned nothing and one that found nothing are
  byte-identical**: no output, exit 0. If you have narrowed the path, check
  the file queue, or plant a violation and confirm it is caught.
- **PHPStan does not grade `tests/`** here. Pointing it at a test path prints
  *"No files found to analyze"*, which is an empty scan, not a pass.

## Before you open the merge request

- The change is exercised on a real site, not only in a unit test. A green
  test proves the code is well-formed; it does not prove the feature works.
- Anything you claim is dead, redundant or unreachable carries a `file:line`
  from the code that **decides** it. An empty grep and a genuinely absent
  writer produce identical output.
- If you fixed a defect, say what you measured and how: a number a reviewer
  can reproduce, not an adjective.
