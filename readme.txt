=== Orimora Sync ===
Contributors: orimora
Tags: orimora, sync, publishing, import, headless
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.2
Stable tag: 0.5.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Browse a shared Orimora folder and import its published documents into WordPress as drafts.

== Description ==

Orimora Sync turns your Orimora knowledge base into the content source for a
WordPress site. You create a *folder share* in Orimora (a read-only, published-only
token for one collection), then browse that folder in WordPress and import the
documents you want as drafts — Markdown is converted to native Gutenberg blocks,
images are sideloaded into the media library, and each Orimora collection maps to a
configurable post type, taxonomy term and status.

This is an adapter: Orimora owns the title and body, WordPress owns the slug,
publish-status, SEO and image tweaks. Re-importing a document refreshes only the
title and body. Orimora is the source of truth; this plugin pulls via the read-only Pull-API.

Features:

* Browse & import: pick published documents from a shared folder and import as drafts.
* Read-only pull via a folder-share token — no inbound endpoint, nothing to expose.
* Markdown to Gutenberg blocks, with a core/html fallback (no content loss).
* Images sideloaded into the media library (self-hosted, deduplicated).
* Mermaid diagrams rendered client-side from a bundled library (no CDN).
* Configurable per-collection mapping (post type / taxonomy / status).
* Field-ownership-safe re-import (refreshes title + body; keeps your slug/status/SEO).
* "Newer version available" detection per document.

== Installation ==

1. Download "orimora-sync.zip" from the latest GitHub release (it bundles all
   dependencies — no Composer or build step required).
2. In WordPress, go to Plugins -> Add New -> Upload Plugin, choose the zip, then
   activate.
3. In Orimora, open a collection menu -> "Connect to a service" (target: CMS) to
   mint a folder-share token.
4. Under Orimora -> Connection, paste the Orimora URL + token; configure the mapping
   under Orimora -> Mapping.
5. Go to Orimora -> Import to browse the folder and import documents as drafts.

== External services ==

This plugin connects to one external service: the Orimora instance whose address
you enter under Orimora -> Connection. That can be an instance you host yourself
or one hosted for you; the plugin contacts no other Orimora server, and nothing is
sent before a connection is configured. Whoever operates that instance is
responsible for its terms of use and privacy policy. Orimora itself is described
at https://orimora.com.

What is sent to that instance, and when:

* When an administrator opens Orimora -> Mapping, and when a user who may import
  opens Orimora -> Import: a request for the list of shared folders
  (`/api/v1/collections`) and, on the Import page, for the list of published
  documents per folder (`/api/v1/documents`, with the folder id). These answers
  are cached for two minutes.
* When a user imports documents: the same document request with the bodies
  included, and one download per image that an imported document references on
  the Orimora instance.

Every one of these requests carries the folder-share token you configured (as an
`Authorization` header) and whatever WordPress adds to outgoing requests — by
default a User-Agent with the WordPress version and your site address. No data
about your visitors, users or posts is sent. The token is never sent along a
redirect or to any other address.

Images an imported document references on other hosts are downloaded from those
hosts at import time, without the token. Those hosts see the request from your
server. To turn image downloads off altogether, return false from the
`orimora_sync_import_images` filter.

Nothing is loaded from external servers on the front end: the Mermaid library
that renders diagrams is shipped with the plugin.

== Third-party code ==

The plugin is MIT-licensed and bundles the following third-party code.

* Mermaid 11.15.0 — `assets/vendor/mermaid-11.15.0.min.js` is the unmodified
  `dist/mermaid.min.js` of the npm package `mermaid@11.15.0`. It is a minified
  build; the human-readable source is at https://github.com/mermaid-js/mermaid
  (tag `mermaid@11.15.0`). MIT License. The build contains Mermaid's own
  dependencies (among them D3, DOMPurify, KaTeX, Cytoscape and dagre), each under
  its own permissive licence as listed in that repository.
* league/commonmark and the packages it requires (at the time of writing:
  league/config, dflydev/dot-access-data, nette/schema, nette/utils,
  psr/event-dispatcher, symfony/deprecation-contracts, symfony/polyfill-php80) —
  in `vendor/` of the release zip, installed with Composer. BSD-3-Clause and MIT;
  nette/schema and nette/utils are offered under BSD-3-Clause or GPL. Each package
  ships its licence file in its `vendor/` directory, and
  `vendor/composer/installed.json` lists the exact versions of a given zip.

== Changelog ==

= 0.5.0 =
* Security: privilege escalation through the import fixed. The import only
  required `edit_posts` and then wrote posts with the post type and status from
  the mapping. A Contributor could publish content, create posts of any mapped
  post type and overwrite previously imported posts they may not edit. The import
  is now bound to the importing user's capabilities: creating needs the post
  type's `edit_posts` + `create_posts`; a mapped publish/private status needs its
  `publish_posts` (otherwise the post is saved as pending); a re-import needs
  `edit_post` on that post; the mapped term needs `assign_terms`; sideloading
  images needs `upload_files`. The result notice lists what was skipped or
  reduced. If Contributors or Authors had access to the import, review the posts
  imported before this version.
* Security: the folder-share token is no longer sent along a redirect. An Orimora
  URL that answers with a redirect now has to be replaced by the final address
  under Orimora -> Connection.
* Fix: an image larger than 15 MB was stored truncated; it is now rejected.
* Fix: uninstalling also removes the cached API responses.
* Docs: "External services" and "Third-party code" sections; SECURITY.md and
  CHANGELOG.md in the repository.

= 0.4.0 =
* i18n: German translation shipped (English stays the baseline). Adds the
  translation template (.pot) and the `Domain Path: /languages` header, so the
  admin pages follow the site language.

= 0.3.3 =
* Hardening: PHPStan (level 5, WordPress stubs) added to CI — catches undefined
  symbols (the class of fatal seen in 0.3.0/0.3.1) before release. CI now runs on
  PHP 8.2.
* Perf: browse/list API calls are cached briefly (transient) and use a shorter
  timeout, so the admin pages stay responsive (the import step stays uncached).
* Security: warn on the Connection page when the Orimora URL is not HTTPS (the
  token would otherwise travel in clear text).

= 0.3.2 =
* Fix: per-collection mapping never applied — the importer read the document's
  collection/updated fields as snake_case, but the API sends camelCase
  (collectionId / updatedAt). Mappings now match by collection id (what the editor
  stores) and "newer version available" is detected correctly.
* Perf: the Import list no longer downloads full document bodies just to render
  the title/status checklist — markdown is fetched only at import time.

= 0.3.1 =
* Fix: fatal error when opening the Orimora admin pages — the asset enqueue
  referenced the global ORIMORA_SYNC_URL define as a namespaced constant. Added a
  smoke test for the enqueue path.

= 0.3.0 =
* Consolidated admin UI: one top-level "Orimora" menu with Import / Mapping /
  Connection sub-pages (replacing Settings -> Orimora Sync + Tools -> Orimora
  Import). Import stays available to editors; Mapping + Connection are admin-only.
* Mapping is now a row-based editor with dropdowns (collection / post type / status
  / taxonomy) instead of a raw-JSON textarea. Existing settings are preserved.

= 0.2.1 =
* Image import + Mermaid bundling fixes; version bump so installed builds are
  verifiable.

= 0.2.0 =
* Reworked from webhook-push to pull / browse-import: read-only Pull-API client
  (folder-share token), Tools -> Orimora Import page, field-ownership-safe re-import
  (title + body only), "newer version available" detection. Removed the inbound
  HMAC webhook endpoint. Reused Markdown->blocks, image sideload, Mermaid, mapping.

= 0.1.0 =
* Initial scaffold: HMAC ingest, Markdown->blocks (incl. Mermaid), media-library
  image import, bundled Mermaid, admin-generated secret, mapping, upsert.
