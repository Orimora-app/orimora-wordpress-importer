# Changelog

Notable changes to Orimora Sync, newest first. Versions follow
[Semantic Versioning](https://semver.org/). A date is given where a release tag
exists.

## 0.5.0

### Security

- **Privilege escalation through the import (fixed).** The import only required
  `edit_posts` and then wrote posts with the post type and status from the
  mapping, without checking what the importing user may do. A Contributor could
  publish or privately publish content, create posts of any mapped public post
  type, and overwrite title and body of previously imported posts they may not
  edit. The import is now bound to the importing user's capabilities:
  - creating needs the target post type's `edit_posts` and `create_posts`;
    otherwise the document is skipped;
  - a mapped `publish` or `private` status needs the type's `publish_posts`;
    without it the post is saved as `pending`, as WordPress's own editor does;
  - a re-import needs `edit_post` on that post, checked per post;
  - the mapped term needs the taxonomy's `assign_terms`, and sideloading images
    needs `upload_files`; without them the post is created without the term, or
    keeps the remote image addresses;
  - a mapped status other than draft, pending, publish or private is imported
    as a draft;
  - without a logged-in user nothing is imported.

  The result notice lists what was skipped or reduced for lack of permission.
  If Contributors or Authors had access to the import on your site, review the
  posts imported before this version.
- **The folder-share token is no longer sent along a redirect.** The API client
  does not follow redirects; a redirect answer is reported as an error. The image
  sideloader follows redirects itself and sends the token only to the Orimora
  origin (same scheme, host and port as the configured URL). A redirect away from
  the Orimora host is now also checked by WordPress's guard against requests to
  internal addresses.

### Fixed

- An image larger than 15 MB was stored truncated at exactly 15 MB. A download
  that reaches the limit is now rejected.
- Uninstalling the plugin also removes its cached API responses.

### Changed

- An Orimora URL that answers with a redirect (for example `http://` redirecting
  to `https://`, or a moved domain) no longer works: enter the final address under
  Orimora → Connection.
- Images on another port or scheme of the Orimora host are treated like images on
  any other host: fetched without the token and only from public addresses.

### Added

- readme.txt: sections on the external service and on bundled third-party code.
- `SECURITY.md` and this changelog.

## 0.4.0 — 2026-11-19

### Added

- German translation, with English as the baseline. The translation template
  (`.pot`) and the `Domain Path: /languages` header are included, so the admin
  pages follow the site language.

## 0.3.3

### Added

- PHPStan (level 5, WordPress stubs) in CI; CI runs on PHP 8.2.
- A warning on the Connection page when the Orimora URL is not HTTPS, because the
  token would otherwise travel in clear text.

### Changed

- Browse and list requests are cached for two minutes and use a shorter timeout;
  the import request stays uncached.

## 0.3.2

### Fixed

- Per-collection mappings never applied: the importer read the document's
  collection and update fields as snake_case, but the API sends camelCase.
  Mappings now match by collection id, and "newer version available" is detected.

### Changed

- The Import list no longer downloads document bodies; Markdown is fetched only
  at import time.

## 0.3.1

### Fixed

- Fatal error when opening the Orimora admin pages.

## 0.3.0

### Changed

- One top-level "Orimora" menu with Import, Mapping and Connection pages. Mapping
  and Connection are for administrators only.
- The mapping is a row-based editor with dropdowns in place of a JSON textarea.

## 0.2.1

### Fixed

- Image import and the bundled Mermaid library.

## 0.2.0

### Changed

- Reworked from webhook push to pull: a read-only API client with a folder-share
  token, an Import page, and a re-import that replaces title and body only.

### Removed

- The inbound webhook endpoint.

## 0.1.0

- Initial version.
