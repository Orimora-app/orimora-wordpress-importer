<?php

/**
 * Runs when the plugin is deleted via the WordPress admin. Removes the plugin's
 * options, cached API responses and post/attachment meta. Imported posts and media are intentionally
 * left in place (they are now first-class WordPress content the operator owns).
 *
 * @package Orimora\Sync
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

// Note: single-site scope. On a multisite network this cleans only the current
// site's options; a network-wide purge would loop get_sites() (left out by
// design — most installs are single-site).
delete_option('orimora_sync_settings');
delete_option('orimora_sync_url');
delete_option('orimora_sync_token');
delete_option('orimora_sync_secret'); // legacy (pre-0.2 webhook model)

// Cached browse/list responses of the API client: transients named
// orimora_sync_c_<hash>. The transient API has no delete-by-prefix, so their
// option rows (value + timeout) are removed directly. With a persistent object
// cache transients are not stored in the options table at all; there they
// expire on their own within two minutes (the client's cache lifetime).
global $wpdb;
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like('_transient_orimora_sync_c_') . '%',
		$wpdb->esc_like('_transient_timeout_orimora_sync_c_') . '%'
	)
);

// Drop the sync bookkeeping meta from all posts/attachments site-wide
// (delete_all=true). Content + media are intentionally kept. The keys are
// plugin-prefixed, so a cross-plugin collision is not a realistic concern.
foreach (['_orimora_id', '_orimora_channel_id', '_orimora_updated_at', '_orimora_src'] as $meta_key) {
	delete_metadata('post', 0, $meta_key, '', true);
}
