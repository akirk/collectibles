# Build on Collectibles

Collectibles is an open-source WordPress app you can use as the foundation for a
personal collection or inventory app. Reuse its catalog, photos, search, lots,
exports and permissions, then add the parts your collection needs. This guide is
for developers and coding assistants adapting the plugin; it describes the code
in this repository. Read [AGENTS.md](AGENTS.md) for additional implementation rules.

## What you can reuse today

- Collections of coins, stamps, banknotes, trading cards, records, books, comics,
  watches, brick sets, and a generic kind.
- Kind-specific fields and grading scales, plus shared fields for status, year,
  catalog number, storage and acquisition details.
- Photos, tags, wishlists, search, collection currencies and inventory totals.
- Multiple lots per item, with condition, quantity and prices per lot.
- CSV export and import, and optional Numista and Rebrickable lookups.
- A private app at `/collectibles/`, with optional public or unlisted projections
  of selected items and browser-side comparison of shared collections.
- Authenticated abilities to list collections, search and read items, look up
  catalog entries, and add, update or delete items. See the
  [ability documentation](README.md#ai-assistant-abilities) and
  [ability definitions](src/class-abilities.php) for inputs and permissions.

The plugin is [GPL-2.0-or-later](LICENSE). It requires WordPress 6.0+, PHP 7.4+
and the [WpApp framework](https://github.com/akirk/wp-app), installed through
Composer. Assistant access additionally requires the WordPress Abilities API
and a client connection; installing Collectibles alone does not connect an AI.

## Possible adaptations

These are ideas for extensions, not features already provided by the plugin:

| Request | Reuse | Add |
| --- | --- | --- |
| Catalog my board games | Collections, items, photos, tags, search, prices | A board-game kind with player counts, play time and publisher |
| Track games lent to friends | Existing items and private collection access | Borrowers, loans, due dates and returns |
| Remember when we played each game | Existing item identity and detail pages | Repeatable play sessions, dates and participants |
| Catalog another kind of physical object | Schema-driven fields, grading, forms and exports | A kind definition and its domain-specific fields |

## Where changes belong

| Concern | Starting point |
| --- | --- |
| Kinds, kind-specific fields, grades and catalog labels | [Schema::get_kinds()](src/class-schema.php) |
| Shared fields, sanitization, values, lots, photos and queries | [Item](src/class-item.php) |
| Collection kind, currency and ownership | [Collection](src/class-collection.php) |
| App routes, registration, assets and deletion handling | [App](src/class-app.php) |
| Forms and private views | [templates/](templates/) and [field input partial](templates/_field-input.php) |
| CSV import and export | [Csv](src/class-csv.php) |
| AI tools and their input/output schemas | [Abilities](src/class-abilities.php) |
| Public projections and sharing rules | [Sharing](src/class-sharing.php) |
| Appearance | [assets/collectibles.css](assets/collectibles.css) |

### Adding a collection kind

Add an entry in `Schema::get_kinds()` with a stable slug, `label`, `noun`, `icon`,
`thumb`, `fields` and `grades`, following an existing kind. A field defines a
stable `key`, translated `label`, supported `type` and any type-specific options.
Consult the field input partial and `Item::sanitize_field_value()` before choosing a
new field type. Keep unrelated fields under distinct keys: metadata is registered
on the union of all kinds' fields, so reusing a key shares its storage identity.

Forms, item details, metadata registration and CSV columns derive from these
definitions. Put ordinary kind-specific fields in the schema rather than adding
branches to templates. New fields remain private unless deliberately marked
`public => true`; review the sharing projection before exposing a field.

There is currently no filter to register kinds or replace templates from a
companion plugin. Adding a kind requires changing this plugin's source. If an
independently maintained extension is needed, introduce and document a suitable
hook first; do not assume one exists. Keep source customizations in version
control and reconcile them when updating the plugin.

### Data model and compatibility

There are no custom tables. `coll_collection` posts hold collections;
`coll_item` posts belong to them through `post_parent`. Field values are post
meta, `coll_tag` is the item taxonomy, and photos are WordPress attachments.
Collections and items belong to their authors. Private app access requires a
login and `edit_posts`; preserve the per-object capability checks for reads and
writes, including any new routes and abilities.

Use `Item::get_lots()` and `Item::get_totals()` for quantities and money. One lot
uses scalar metadata; several lots use the `lots` array. Prices are per piece
and totals use the collection currency. A loan should not turn an owned game
into a sold item or remove it from owned inventory totals.

`Item::save_values()` expects the complete field set and deletes empty fields;
it is not a partial-update API. Inspect existing ability update handling before
adding a mutation. Preserve stored keys, kind slugs and existing catalog data;
if their meaning changes, plan an explicit migration.

Public pages receive projected data, not raw item metadata. Keep borrower names,
play participants and other personal information private by default. Existing
Numista import restrictions must also survive changes to fields and sharing.
See [AGENTS.md](AGENTS.md) for the lots and sharing invariants.

## Example: adapt it for board games

1. Add a `board_games` kind in `Schema::get_kinds()`, with fields such as
   `publisher`, `min_players`, `max_players` and `play_minutes`. Reuse the shared
   year, photos, tags, status and lot fields.
2. Create a board-game collection and verify that those fields save, reload,
   appear in search and survive a CSV export/import round trip.
3. Design loans and play sessions separately: each game can have many of each.
   These need new storage and workflows; adding a single schema field will not
   provide a history. Decide whether loans refer to an item or a particular copy
   when an item has multiple lots or quantities.
4. Add the required routes, forms and permission checks, then any corresponding
   abilities. Keep the existing collection and item identifiers so the new
   workflows refer to the catalog already in use.
5. Verify the new behavior alongside another existing kind, including totals,
   exports and public sharing. Include regression coverage appropriate to the
   functionality added.

## Contribute reusable improvements upstream

When an adaptation produces a feature useful to other collectors, consider
contributing it back to [the source repository](https://github.com/akirk/collectibles).
Bug fixes, support for another collection kind, better imports, accessibility
improvements and well-scoped extension hooks are good candidates. Describe the
shared problem and expected behavior so maintainers can assess the change.

Keep reusable improvements separate from personal preferences such as a custom
layout, a preferred default or a household-specific workflow. A board-game kind
may be useful upstream even if your own scoring rules or lending reminders stay
in your customization. Split these into focused commits or pull requests rather
than requiring maintainers to accept the entire personalized app.

Include relevant verification and explain compatibility with existing data.
For larger additions such as loan histories, open an issue to discuss the model
and scope before preparing an upstream implementation. Upstream acceptance is a
maintainer decision; keep the customization usable independently while it is
being reviewed. Coding assistants should identify reusable candidates and suggest
an upstream contribution, then get the user's authorization before publishing it.

## Run and verify an adaptation

For an immediate browser preview, open the repository's
[Playground blueprint](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2Fakirk%2Fcollectibles%2Fmain%2Fblueprint.json).
It installs the source from `main`. To preview your own branch, copy
[blueprint.json](blueprint.json), change the Collectibles install step's `ref`
to your branch, and load that blueprint in Playground. The separate WpApp step
supplies the framework for this source preview. A preview of `main` does not
include uncommitted local changes.

For local development, put this checkout in a development WordPress site's
`wp-content/plugins/collectibles` directory, then run from the checkout:

```sh
composer install
wp --path=/path/to/wordpress --url=https://collectibles.test plugin activate collectibles
composer lint
```

Replace the WordPress path and URL with your development installation. Sign in
as a user who can edit posts and visit `/collectibles/`. Use a disposable site
with sample data for adaptations.

Existing offline checks run through WP-CLI as an editor:

```sh
wp --path=/path/to/wordpress --url=https://collectibles.test --user=editor eval-file tests/field-totals.php
wp --path=/path/to/wordpress --url=https://collectibles.test --user=editor eval-file tests/csv.php
wp --path=/path/to/wordpress --url=https://collectibles.test --user=editor eval-file tests/abilities.php
```

These scripts create temporary records and clean them up. Choose additional
checks from [tests/](tests/) for sharing, indexing and catalog integrations.
For browser logic, install the test dependencies and run the existing scripts:

```sh
npm --prefix tests install --ignore-scripts --no-audit --no-fund
npm --prefix tests test
```

[The test workflow](.github/workflows/tests.yml) demonstrates running all offline
checks in a fresh WordPress installation. Catalog integration checks should use
fixtures or cached responses rather than spending real API quotas.

## Prompt for a coding assistant

> Adapt Collectibles for [my requirements]. Read BUILDING-ON.md and AGENTS.md,
> inspect the current source, and explain which requirements are already covered
> and which need implementing. Reuse the existing catalog and schema-driven
> interface. Check for actual extension points before proposing a companion
> plugin. Preserve existing data, permissions, lot totals and sharing rules.
> Implement the missing behavior and provide a preview plus relevant verification.
> Identify broadly useful improvements that could be contributed upstream, keeping
> them separate from personal preferences. Ask before publishing a contribution.
