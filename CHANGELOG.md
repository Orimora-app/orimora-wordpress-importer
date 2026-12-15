# Changelog

Notable changes to Orimora Sync, newest first. Versions follow
[Semantic Versioning](https://semver.org/). A date is given where a release tag
exists.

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
