# AGENTS.md

## Project Overview

A WordPress plugin powered by WpApp (`akirk/wp-app`) for cataloging
collections of physical objects: coins, stamps, banknotes, trading cards,
records, books, comics, watches, and a generic catch-all kind.

- Plugin slug / text domain: `collectibles`
- Namespace: `Collectibles\` (classes live in `class-<kebab>.php` files per
  WordPress convention; the autoloader in `collectibles.php` bridges the two)
- Requires PHP 7.4+, WordPress 6.0+
- Base app URL path: `/collectibles/`
- Access: `require_login`, capability `edit_posts`

## Domain Notes

- A **collection** groups items of one **kind**. The kind is the pivot of the
  whole app: it decides which extra fields the items carry and which condition
  scale they are graded on.
- An **item** is one physical piece (or a stack of identical ones — it has a
  quantity). Items are children of a collection via `post_parent`.
- **Kinds, their fields, their grading scales, the aspect ratio their
  thumbnails are boxed in and the wording of the shared catalog number field
  are declared in one place**, `Schema::get_kinds()`. The
  catalog number stays one meta key for every kind — only its label and
  placeholder change, so banknotes ask for a Pick number and coins for a KM
  number. Adding a kind is one array entry; the forms, detail view, CSV export,
  meta registration and the preview under the kind picker on the collection
  form all derive from it. Resist adding kind-specific
  branches to templates.
- Items of every kind share one post type, so post meta is registered on the
  *union* of all kinds' fields (`Schema::get_all_fields()`). Two kinds may
  reuse a key on purpose — coins and banknotes both have a `denomination`.
- A stored condition slug always belongs to some kind's scale. If a collection
  changes kind, old values stay in the database and
  `Schema::get_grade_label()` falls back to the raw slug.
- Only statuses in `Schema::get_owned_statuses()` count towards money and piece
  totals; a wishlist entry is not a possession.
- Prices are recorded per collection currency, not per item, so totals never
  mix currencies.
- An item holds one or more **lots**. A stack of the same note is not one
  homogeneous thing — one copy can be uncirculated and two well used, bought at
  different times for different money — so condition, piece count, price paid
  and estimated value belong to a lot rather than to the item. Everything else
  (what the piece is, where it comes from, its photos) stays on the item.

### Lots

`Item::get_lot_field_keys()` names the four keys; a field definition carrying
`'lot' => true` is one of them, which is how the templates know to leave them
out of the ordinary field grid.

Storage has two shapes and exactly one reader, `Item::get_lots()`, which always
returns at least one lot:

- **One lot** — the four values sit in plain meta, exactly as every item stored
  them before lots existed. Nothing migrates, and the common case reads and
  writes the same rows it always did.
- **Several lots** — the `lots` meta holds the array and the four scalar keys
  are deleted, because they cannot describe more than one condition without
  lying about the others.

`Item::save_lots()` (called from `save_values()`) picks the shape from what was
submitted, so an item moves between the two by editing. Read totals through
`Item::get_totals()` and never by multiplying a single price by a quantity:
prices are per piece, per lot. `Item::get_values()` reports the first lot for
its four keys so a caller that wants one value per field still gets one.

Consequences worth knowing: a piece count of 0 means zero pieces, an unset one
means one piece; the CSV writes one row per lot, alike but for the four lot
columns; and sorting by value, the card's price and the "above what you paid"
line are all about the item as a whole, not one piece of it.

## Architecture

- `collectibles.php` — bootstrap: vendor autoload, class-file autoloader,
  `plugins_loaded` / activation / deactivation hooks.
- `src/class-app.php` — `App extends WpApp\BaseApp`. Builds the `WpApp`
  instance, registers post types, taxonomy and meta, enqueues the stylesheet on
  app requests, declares routes and menu items, and cascades deletions.
- `src/class-schema.php` — the kind definitions: labels, icons, thumbnail
  ratios, fields, grades, plus the item statuses.
- `src/class-collection.php` / `src/class-item.php` — post types, meta
  registration, sanitizing, reading and querying.
- `src/class-numista.php` — the Numista v3 API client and the mapping from a
  catalogue entry onto item fields.
- `src/class-catalog.php` — shared photo import parent for Books and Rebrickable: authorization, locking, media attachment creation and attribution.
- `src/class-books.php` — ISBN checksums, cached Open Library edition/author reads and book field mapping.
- `src/class-geography.php` — territories, continents, flags and the world map
  used by the Origins page.
- `src/class-csv.php` — CSV export.
- `src/class-abilities.php` — Abilities API catalog reads, external lookups and item creation.
- `templates/` — one PHP template per route, plus partials prefixed with `_`
  (`_head.php`, `_foot.php`, `_item-card.php`, `_field-input.php`), which the
  PHPCS filename sniff is configured to skip.
- `assets/collectibles.css` — the whole UI, light and dark.

### Routes

Registered in `App::setup_routes()`, under `/collectibles/`:

- `` (index), `search`, `origins`, `settings`
- `new`, `{id}`, `{id}/edit`,
  `{id}/export`
- `{collection_id}/item/new`,
  `{collection_id}/item/{id}`,
  `{collection_id}/item/{id}/edit`

Build in-app URLs with `Collectibles\App::get_url( $path )` and asset URLs with
`App::get_asset_url( $relative )`.

### Public sharing

Private collection management stays under `/collectibles/`, including
`{id}/sharing`. `Sharing` serves anonymous public projections before private routing at
`/collectibles/{slug}/`, with item pages under `/{item_slug}/`. Never relax the
private app or its REST capabilities to support public pages.

Sharing defaults to private. Unlisted pages are accessible by URL but excluded from the public directory; public pages are listed when the directory is enabled. Owners enable a public page and choose its items with AJAX switches on
the collection overview, visible only while sharing is enabled. New items default
to private; owners can choose shared for future additions while sharing is enabled. Legacy all-items
sharing is frozen to its currently published items on first read. Preview uses the same public
projection without saving settings. The public description is separate from
private collection notes. Only field definitions with `'public' => true` are
projected; new fields stay private by default. Prices, lots, acquisition and
storage details, serial numbers, personal notes and tags are excluded. Public
templates receive projected arrays rather than raw posts or item metadata.
Pages use no-store headers and recheck sharing on every request. Indexing is
discouraged by default. Administrators can opt the directory and public collections
(including shared item pages) into indexing separately in Settings; both respect
WordPress’s `blog_public` setting. Unlisted collections, previews, JSON and
unavailable pages always discourage indexing. Upload URLs retain WordPress's existing public-file behavior.

### Numista lookups

Lookups always fill the item form, carrying a
signed `coll_numista_source` token scoped to user and collection, containing
hashes of normalized imported fields and title. `Item::save_values()` stores
these in private `_coll_numista_sources` meta; `Numista::get_imported_keys()`
removes markers when values actually change. Users may also independently
confirm individual fields with `coll_numista_own[]`; `Item::save_values()` applies
these confirmations only on save. Unchanged, unconfirmed values stay private.
Live indicators run client-side using normalized values and SHA-256 source
hashes. There is no status AJAX endpoint. `coll_numista_private[]` explicitly
restores the current value as a private baseline. `_coll_numista_history` keeps
released fields toggleable after save/reload; public restrictions still read
only `_coll_numista_sources`. A field definition's `numista_exempt` flag exempts
catalogue numbers, origin, denomination and Numista IDs from these restrictions.
Cleared values have no visible controls or active private marker. The overview
sharing toggle shows a warning while the title still has an active import marker;
the same warning is returned for individual and bulk sharing updates. Notes are
always private and are not monitored.
Legacy linked items conservatively snapshot all nonempty non-lot fields and
name before editing or public projection. Numista identifiers are exempt.
All public projections (including preview, JSON and comparison) omit imported
fields and replace an imported title with a generic label. Items with imported names use
opaque public slugs so imported titles cannot leak in URLs. Own photos remain
shareable. Abilities pass `numista_source` from lookup to creation; older clients
without the token get conservative legacy restrictions. Test offline with
`wp --url=alex.kirk.at --user=<editor> eval-file tests/numista-sources.php`.

Coins and banknotes can be filled in from the Numista catalogue. The public
catalogue pages sit behind a bot challenge, so the plugin uses the v3 API at
`api.numista.com`, which needs credentials the user registers for their own
Numista account: client name, client id and API key, kept in user meta and
edited at `/collectibles/settings/`. `COLLECTIBLES_NUMISTA_API_KEY` in
wp-config.php overrides the stored key.

A lookup reads two endpoints, because Numista splits the data in two: the
**type** says what the piece is (denomination, size, watermark, printer,
catalogue references), while an **issue** says which one you are holding (year,
mint letter, signatures, and a more precise catalogue number). Signatures and
mint letters are *only* on the issue. So a new piece costs two calls, and the
form offers an issue picker when a type has more than one.

The key is metered at 2000 calls a month, so treat every call as expensive:

- Answers are cached per endpoint and language for a year. Never cache them
  without an expiry — a non-expiring transient is autoloaded on every request.
- `Numista::record_call()` counts each request against a per-user monthly
  budget, and `request()` refuses once it is spent. Cache hits are free and keep
  working after the budget runs out; a call that never reached the quota (a
  transport error, or a key Numista rejects) is refunded.
- When testing, do not call the API. Seed the transients with a record that was
  already fetched — `wp eval` on the live site can dump one — and the whole form
  flow runs offline. The synthetic records in the mapping tests exercise
  `map_type()` for free.
- The documented base is `https://api.numista.com/v3` and `lang` officially
  takes `en`, `es` and `fr`, though `de` is served too.

Catalogue photos cannot be imported: `en.numista.com` answers a server-side
request for an image with the same bot challenge as the rest of the site, and a
real browser without Numista cookies gets it too, so hotlinking fails as well.
Photos are the collector's own, uploaded through the form.

Which catalogue number a kind files items under is declared as `codes` on the
kind's `catalog` entry (`P` for banknotes, `KM` for coins); other references in
the entry are appended to the item's notes.

### Book lookups

Books use Open Library's `/isbn/{isbn}.json` edition endpoint and resolve author
names from `/authors/{id}.json`, falling back to the single work's author roles
when an edition has no authors. No API key or Calibre installation is needed.
Structured work series are resolved through `/works/{id}.json` and
`/series/{id}.json` when the work has one series; only numeric positions are
imported. Edition language codes become editable language names.
Book language names, aliases and picker options derive from `Books::LANGUAGES`;
`Series` prepares display values and leaves the series template to render them.
`Books::normalize_isbn()` accepts ISBN-10/13 with spaces, hyphens and an optional
ISBN prefix, and checks their checksums. ISBN sanitizing is declared on the schema
field; the form rejects invalid nonempty ISBNs before saving. Series and
`series_index` are separate fields; fractional numbers such as 0.5 are supported.
Series numbers are never inferred from titles, ranges or ambiguous memberships. The lookup fills a draft and immediately previews the matched edition cover, preserves
other entered fields and waits for the ordinary save. It also works through the
catalog lookup ability. Successful API responses have a one-year expiry; a
site-wide lock spaces uncached requests by at least one second. A 429 adds a
one-minute cooldown. Saving a book with an ISBN and no photos imports a provider-issued cover ID
from `covers.openlibrary.org`, as its front and featured photo. Existing photos
win, unavailable covers are normal, and other import failures keep the book saved.
The form and add-item ability share `Books::import_photo()`. Test offline in CI with
`tests/books.php`; seed edition, author, work and series transients instead of calling the API.

### More from this series

Private book detail pages load their series section separately through an item-scoped
nonce on the same authorized route. `Series::get_for_item()` checks both item and
collection capabilities. `Books::get_series_catalog()` reads ordered series seeds
and one batch of edition suggestions, defaulting to the book's stored language
(or the provider edition language). Edition subtitles and edition-specific covers
are shown. A required language is carried into the ordinary ISBN lookup and checked
against the authoritative edition record before preparing the draft.

Match presence by work, not by ISBN alone: use verified saved work identities,
metadata caches, exact edition ISBNs, then batched resolution of older unlinked
ISBNs. `_coll_book_identity` is private and scoped to the current ISBN; changing
ISBN invalidates it. Count titles once, keep wishlists separate, and never search
another collection for membership. Reads do not create books. The card actions
POST to the existing authorized lookup form and require the ordinary save. Show
at most three series and the first 100 titles of each, with a full-series link.
Seed endpoint caches in `tests/book-series.php`; no live API requests are needed.

### Geography

Where an item comes from is one field: `origin_code`, a stored (lowercased,
because `sanitize_key()` lowercases select values) territory code picked from a
list — either an ISO 3166-1 country or one of the historic issuers in
`Geography::get_historic_issuers()`. Who issued it is a separate fact, the
`issuer` field on coins and banknotes: the bank or authority behind the piece,
which Numista calls the issuing entity.

A historic issuer keeps a row of its own under its own name and carries the
present-day territory it sat in, so Austria-Hungary is listed separately but
shades Austria on the map. The list counts issuers; the map counts territories,
so the two numbers differ where both exist.

- The country/continent table is generated from ICU's `territoryContainment`
  data, with English names embedded as a fallback for installs without `intl`.
  Regenerate it rather than editing entries by hand.
- Names are localized through `Locale::getDisplayRegion()` for the *reader's*
  locale; flags are built from the code's regional indicator letters.
- `Geography::find_by_name()` matches a name against every territory in the
  reader's language and in the languages Numista answers in, with accents
  folded so "Osterreich" still finds Austria. Naming 252 territories is
  hundreds of ICU calls, so the folded index is built once per language per
  request — keep it that way, and never build a `Transliterator` inside a loop.

Placing a Numista issuer goes through `Numista::place_issuer()`, which tries
the **issuer slug** first and the **display name** second:

- The slug is the French name of the place — `estonie`, `autriche`,
  `etats-unis`, with a `_section` suffix where Numista groups a country's
  issuers. Unlike the display name it reads the same whatever language the
  catalogue answered in, and it does nearly all the work: of the catalogue's
  top-level issuers, 190 resolve by slug against 7 by English name.
- The name catches the rest, including `tchecoslovaquie` and `ottoman`, which
  land on the curated historic issuers rather than on nothing.

Numista also has a `/issuers` endpoint whose tree would place the issuers a
name cannot — a provincial mint, or East Germany under Germany. That was built
and then removed: it cost ~150 lines, a 290KB cached map and a yearly call to
place items nobody had yet. If deep issuers start arriving unplaced often
enough to annoy, that is where to look; the shape of the data is that every
issuer has a `parent`, and level-1 roots resolve by the same name matching.
Until then an unplaced item simply waits for someone to pick its origin from
the dropdown.
- `assets/world.svg` is generated from Natural Earth's public domain boundaries
  (see the comment at the top of the file). The Origins page inlines it and
  emits one CSS rule per shaded territory.

### Storage model

No custom tables:

- `coll_collection` — a collection; meta `kind`, `currency`
- `coll_item` — an item, child of a collection via `post_parent`; one meta key
  per field, including `numista_id` for coins and banknotes, which links the
  item back to its catalogue entry
- `coll_tag` — the shared, flat tag taxonomy on items
- photos — ordinary attachments parented to the item. `photo_front` and
  `photo_back` meta point at the two named slots; the front doubles as the
  featured image, and `Item::get_photo_ids()` leads with front, then back, then
  the rest. Deleting a photo must go through `Item::forget_photo()` so a slot
  never points at a gap.

Meta is registered with `show_in_rest` and a per-post `auth_callback` that
checks `edit_post`.

### Querying

`Item::query()` runs one `get_posts()` narrowed by collection (or by the
current user's collections) and then filters and sorts in PHP. That is
deliberate: a personal catalog is small, and it lets the free-text search cover
titles, notes, tags and every meta value in one pass, which stacked meta
queries cannot do. If a catalog ever grows past a few thousand items, that is
the place to revisit.

`Item::save_values()` writes the whole field set for a kind and deletes the
meta rows for empty values, so it expects a complete form submission, not a
partial patch.

## Tooling

- WP-CLI is available as `wp`. The relevant site is a multisite blog; use
  `wp --url=alex.kirk.at ...`.
- Composer scripts: `composer lint` (PHPCS), `composer format` (PHPCBF),
  `composer make-pot` / `update-po` / `make-mo` / `i18n`.
- PHPCS prefixes whitelisted for `WordPress.NamingConventions.PrefixAllGlobals`:
  `coll`, `collectibles`, `Collectibles`. Template variables are therefore all
  `$coll_…`.
- `phpcs.xml.dist` is clean; keep it that way.

## Style

- Brass `#a9762b` on warm paper, with verdigris `#3e6f63` for links and
  positive states. Both themes are defined in `assets/collectibles.css`.

### Client-side comparison

Public collection overview pages include a comparison form (omitted from
item pages and previews). Both collections use only public projections; no
login is needed. The browser fetches a pasted public URL with `?format=json` directly, without credentials
or a referrer; no remote URL or comparison data goes to the private server.
Public collection and item URLs support this JSON representation with wildcard
CORS, no-store headers and the same sharing checks as HTML. Version 1 includes
`kind` and public `fields` with stable `key`, string `raw`, `label` and formatted
`value`. Never add private matching identifiers outside the public allowlist.
Comparison groups cards in the existing gallery under full-width headings,
including cards built in the browser for items unique to the pasted collection.
Gallery and Detailed apply to every group. Remote text uses textContent and
remote links and image URLs accept HTTP(S) only.
Comparison uses catalog number, origin and year, falling back to title; it
compares item presence, not quantities, and remote results cover shared items
only. Run `node tests/comparison.js` for browser logic checks without HTTP.

When comparing from a private collection, remote-only cards offer wishlist and
owned actions. These POST public descriptive fields to the authorized new-item
form with a collection-scoped nonce. The form allows only public, non-lot schema
fields, sanitizes them and waits for the ordinary save before creating anything.
Photos and private details are not copied. On public comparisons, cards only in
this collection link back to the pasted collection URL with a `#coll-add=`
fragment containing public fields and the desired status. No collection list is
rendered. On the receiving site, an authenticated owner gets the same authorized
prefill form; guests get a sign-in link preserving the fragment. Comparison URLs
are remembered per page in tab session storage, so returning from an item
restores the comparison without sending the URL to the server.

Comparison add actions use labeled star/check icons inside each card heading.
Shared Numista and Rebrickable IDs are public schema fields; an authorized
shared prefill seeds the configured provider lookup input (Rebrickable falls
back to the LEGO catalog number). Fetch stays explicit, and catalogue submits
preserve the draft status and fields outside Rebrickable bulk mode.
