<?php
/**
 * Plugin Name:       Orimora Sync
 * Plugin URI:        https://orimora.com
 * Description:       Browse a shared Orimora folder and import its published documents as WordPress drafts (pull). Markdown → Gutenberg blocks, image sideload, configurable per-collection mapping.
 * Version:           0.4.0
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Author:            Orimora
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       orimora-sync
 * Domain Path:       /languages
 *
 * Implements the consolidated publishing model (browse-import via the Orimora Pull-API): a CMS pulls (browse-import) from a
 * folder share — Orimora owns title + body, the CMS owns SEO/slug/publish-status.
 *
 * @package Orimora\Sync
 */

declare(strict_types=1);

namespace Orimora\Sync;

defined('ABSPATH') || exit;

const VERSION = '0.4.0';
/** Options row holding the mapping table + fallback target. */
const OPTION_KEY = 'orimora_sync_settings';
/** The Orimora base URL (e.g. https://wiki.example.com). Constant ORIMORA_SYNC_BASE_URL wins. */
const URL_OPTION = 'orimora_sync_url';
/**
 * The folder-share read token (kb_…). Stored autoload=no so it is not loaded on
 * every request and is easy to wipe on uninstall. The `ORIMORA_SYNC_TOKEN`
 * wp-config constant, if defined, overrides it (keeps it out of the database).
 */
const TOKEN_OPTION = 'orimora_sync_token';
/** Post-meta keys for idempotent import + "newer available" detection. */
const META_ID = '_orimora_id';
const META_UPDATED = '_orimora_updated_at';
/** Attachment-meta key linking a sideloaded media item to its Orimora source URL. */
const META_IMAGE_SRC = '_orimora_src';

// Asset base (computed once; used to enqueue the bundled Mermaid library).
\define( 'ORIMORA_SYNC_FILE', __FILE__ );
\define( 'ORIMORA_SYNC_URL', plugin_dir_url( __FILE__ ) );

// PHP version guard. WordPress already blocks activation below the "Requires PHP"
// header, but this also covers an already-active install on a downgraded server and
// — crucially — replaces Composer's platform_check, which aborts with a fatal
// (white screen) that only confuses users. `platform-check` is disabled in
// composer.json so the autoload never fatals; we surface a clean admin notice here
// and stop loading before any 8.2-only dependency code runs.
if (PHP_VERSION_ID < 80200) {
	add_action('admin_notices', static function (): void {
		echo '<div class="notice notice-error"><p>';
		printf(
			/* translators: %s: the current PHP version. */
			esc_html__(
				'Orimora Sync requires PHP 8.2 or newer. This site runs PHP %s. Please ask your host to upgrade PHP, then the plugin will activate.',
				'orimora-sync'
			),
			esc_html(PHP_VERSION)
		);
		echo '</p></div>';
	});
	return;
}

// Composer autoload (league/commonmark + the plugin's own PSR-4 namespace). Bundled
// in the release zip; absent only on a raw git checkout.
$orimora_autoload = __DIR__ . '/vendor/autoload.php';
if (!is_readable($orimora_autoload)) {
	add_action('admin_notices', static function (): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__(
			'Orimora Sync could not load its dependencies. Please reinstall the plugin from the official release zip.',
			'orimora-sync'
		);
		echo '</p></div>';
	});
	return;
}
require $orimora_autoload;

add_action('plugins_loaded', static function (): void {
	Plugin::instance()->boot();
});
