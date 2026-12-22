# Orimora Sync — WordPress adapter

Import **published Orimora documents** into WordPress as posts/pages by
**browsing a folder share and pulling** them. Orimora is the source of truth for
title + body; WordPress owns slug, publish-status, SEO and image tweaks. It pulls via the Orimora Pull-API (see the docs site).

> **Status:** v0.5.0. Pull / browse-import model. Working core: read-only Pull-API
> client (folder-share token), **Browse & Import** admin page, Markdown → Gutenberg
> blocks, **images sideloaded into the media library**, **Mermaid bundled locally
> (no CDN)**, row-based per-collection mapping editor, field-ownership-safe re-import,
> English + German.

## How it works

```
Orimora (folder share) ──GET /api/v1/documents?format=markdown (Bearer kb_…)──▶ WordPress (browse → import draft)
```

1. In **Orimora**, open a collection's menu → **"Connect to a service"**, target
   **CMS** — this mints a read-only, published-only **folder-share token** (`kb_…`).
2. In **WordPress → Orimora → Connection**, paste the Orimora **URL** and the
   **token**. Under **Orimora → Mapping**, set post type / status / taxonomy per
   collection.
3. Go to **Orimora → Import**: browse the shared folder's published documents,
   select the ones you want, and **import as drafts**. Markdown becomes native
   Gutenberg blocks and images are sideloaded into the media library.
4. **Re-import** an already-imported document (when it shows "newer version
   available"): it replaces **title + body only** — your slug, status, SEO and image
   edits are kept (field-ownership contract).

## Install (users)

Download `orimora-sync.zip` from the latest [GitHub release](../../releases) and upload
it via **Plugins → Add New → Upload Plugin**. The zip bundles all dependencies — there is
**no** Composer or build step. (Do not install by cloning this repo: `vendor/` is not
committed, so the plugin would not boot.)

## Install (development)

```bash
composer install            # league/commonmark + dev tools (creates vendor/)
# symlink or copy this directory into wp-content/plugins/orimora-sync
```

`vendor/` is gitignored and is bundled into the release zip by the release workflow — see
`.github/workflows/release.yml`. Never ask end users to run `composer install`.

The connection is configured in **Orimora → Connection**. The token is stored in
an `autoload=no` option. Operators who prefer to keep secrets out of the database can
pin them in `wp-config.php` (these override the stored values):

```php
define( 'ORIMORA_SYNC_BASE_URL', 'https://wiki.example.com' );
define( 'ORIMORA_SYNC_TOKEN', 'kb_…' );
```

## Test

```bash
composer install
vendor/bin/phpunit tests/   # WP-free unit tests (MarkdownToBlocks, OrimoraClient)
```

## Security

- **No inbound endpoint.** The trust boundary is _outbound_: the plugin calls
  Orimora with the folder-share token via the WordPress HTTP API. The token is
  read-only + published-only (enforced server-side), so it can neither write nor
  expose drafts.
- Token is never logged or rendered. Admin actions are nonce- + capability-guarded
  (connection and mapping: `manage_options`; import page: `edit_posts`).
- An import does only what the importing user could do in WordPress directly. The
  mapping is not a permission: creating needs the target post type's `edit_posts` +
  `create_posts`, a mapped `publish`/`private` status needs its `publish_posts`
  (otherwise the post is saved as `pending`), a re-import needs `edit_post` on that
  post, the mapped term needs `assign_terms`, and sideloading images needs
  `upload_files`. What was skipped or reduced is listed in the result notice.

## Field-ownership (design §4)

- **Orimora owns** title + body. **WordPress owns** slug, publish-status, SEO, image
  tweaks.
- **First import:** title + body + initial slug + `draft`. **Re-import:** title + body
  only — everything else is left as the editor set it. Re-import is explicit and always
  warned.

## Roadmap (v2)

- **Multiple folder shares** per site (token list + per-import source).
- **Async import:** offload upsert + image sideload to Action Scheduler for large folders.
- **Image SSRF guard / re-import dedup:** restrict sideload to the configured Orimora
  origin; help clean up orphaned image duplicates left by WP's no-in-place-replace rule.

## Contributing

Contributions are welcome. Please read the
[contributing guide](https://github.com/Orimora-app/.github/blob/main/CONTRIBUTING.md)
first: open an issue before larger changes, target the `dev` branch and sign off
your commits (`git commit -s`). Security issues are reported privately, see the
[security policy](https://github.com/Orimora-app/.github/blob/main/SECURITY.md).
