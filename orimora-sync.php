<?php
/**
 * Plugin Name:       Orimora Sync
 * Plugin URI:        https://orimora.com
 * Description:       Browse a shared Orimora folder and import its published documents as WordPress drafts (pull). Markdown → Gutenberg blocks, image sideload, configurable per-collection mapping.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Orimora
 * License:           MIT
 * Text Domain:       orimora-sync
 *
 * Implements the consolidated publishing model (browse-import via the Orimora Pull-API): a CMS pulls (browse-import) from a
 * folder share — Orimora owns title + body, the CMS owns SEO/slug/publish-status.
 *
 * @package Orimora\Sync
 */

declare(strict_types=1);

namespace Orimora\Sync;

defined('ABSPATH') || exit;

const VERSION = '0.2.0';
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

// Composer autoload (league/commonmark + the plugin's own PSR-4 namespace).
$orimora_autoload = __DIR__ . '/vendor/autoload.php';
if (is_readable($orimora_autoload)) {
	require $orimora_autoload;
} else {
	add_action('admin_notices', static function (): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__(
			'Orimora Sync: dependencies are missing — run "composer install" in the plugin directory.',
			'orimora-sync'
		);
		echo '</p></div>';
	});
	return;
}

add_action('plugins_loaded', static function (): void {
	Plugin::instance()->boot();
});
