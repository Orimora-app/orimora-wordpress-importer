# Security policy

## Reporting a vulnerability

Please report a suspected vulnerability privately, not in a public issue or pull
request.

Use GitHub's private vulnerability reporting for this repository: open the
**Security** tab, choose **Advisories**, then **Report a vulnerability**
(<https://github.com/Orimora-app/orimora-wordpress-importer/security/advisories/new>).
The report is visible only to the maintainers.

A useful report says which version is affected, what an attacker needs (WordPress
role, access to the Orimora instance, network position), and how to reproduce it.

## Supported versions

Fixes go into the latest release. Older releases are not patched; update to the
latest release zip.

## What counts

The plugin has no inbound endpoint. What it protects:

- **The folder-share token.** It is stored in WordPress (or set in
  `wp-config.php`), sent only to the configured Orimora origin, never along a
  redirect, and never rendered or logged.
- **WordPress capabilities.** An import does only what the importing user could do
  in WordPress directly: the mapping an administrator configured is not a
  permission. Mapping and connection settings need `manage_options`.
- **The WordPress host as an HTTP client.** Images that documents reference on
  hosts other than the Orimora origin are fetched through WordPress's guard against
  requests to internal addresses.
- **Imported content.** Raw HTML in a document body is escaped, not rendered, and
  only raster images are stored in the media library.

A report that shows a way around one of these is in scope. The Orimora instance
itself is a separate project with its own reporting channel.
