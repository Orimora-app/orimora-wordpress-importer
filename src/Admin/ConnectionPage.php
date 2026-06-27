<?php

declare(strict_types=1);

namespace Orimora\Sync\Admin;

use Orimora\Sync\Settings\Settings;

defined('ABSPATH') || exit;

/**
 * Orimora → Connection (admin-only): the base URL + folder-share read token.
 *
 * The token is NOT a Settings-API field; it is saved via a dedicated,
 * nonce-protected admin-post action into its own autoload=no option. A defined
 * `ORIMORA_SYNC_TOKEN` constant in wp-config.php overrides the stored value.
 */
final class ConnectionPage
{
	public const SLUG = 'orimora-connection';
	public const ACTION = 'orimora_sync_save_connection';

	public function render(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		echo '<div class="wrap orimora-admin">';
		echo '<h1>' . esc_html__('Orimora Connection', 'orimora-sync') . '</h1>';

		$flash = isset($_GET['orimora_conn']) ? sanitize_text_field(wp_unslash($_GET['orimora_conn'])) : '';
		if ($flash === 'saved') {
			echo '<div class="notice notice-success is-dismissible"><p>'
				. esc_html__('Connection saved. Use Orimora → Import to browse and import documents.', 'orimora-sync')
				. '</p></div>';
		}

		// Token is sent as a Bearer header — over http it would travel in clear text.
		$storedUrl = Settings::baseUrl();
		if ($storedUrl !== '' && wp_parse_url($storedUrl, PHP_URL_SCHEME) !== 'https') {
			echo '<div class="notice notice-warning"><p>'
				. esc_html__('The Orimora URL is not HTTPS — the folder-share token would be sent in clear text. Use an https:// URL.', 'orimora-sync')
				. '</p></div>';
		}

		echo '<div class="card orimora-card">';
		echo '<p>' . esc_html__('Create a folder share in Orimora (collection menu → “Connect to a service”, target “CMS”), then paste its base URL and read token here.', 'orimora-sync') . '</p>';

		$url = Settings::baseUrl();
		$tokenFromConst = Settings::tokenIsFromConstant();
		$hasToken = Settings::token() !== '';

		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '" />';
		wp_nonce_field(self::ACTION);
		echo '<table class="form-table" role="presentation"><tbody>';

		printf(
			'<tr><th scope="row"><label for="orimora-url">%s</label></th><td>'
			. '<input id="orimora-url" type="url" name="orimora_url" value="%s" class="regular-text" placeholder="https://wiki.example.com" /></td></tr>',
			esc_html__('Orimora URL', 'orimora-sync'),
			esc_attr($url)
		);

		echo '<tr><th scope="row"><label for="orimora-token">' . esc_html__('Folder-share token', 'orimora-sync') . '</label></th><td>';
		if ($tokenFromConst) {
			echo '<p><em>' . esc_html__('The token is provided via the ORIMORA_SYNC_TOKEN constant in wp-config.php and managed there.', 'orimora-sync') . '</em></p>';
		} else {
			printf(
				'<input id="orimora-token" type="password" name="orimora_token" value="" class="regular-text" autocomplete="off" placeholder="%s" />',
				$hasToken
					? esc_attr__('•••••• (stored — leave blank to keep)', 'orimora-sync')
					: esc_attr__('kb_…', 'orimora-sync')
			);
			echo '<p class="description">' . esc_html__('Shown once in Orimora when you create the share. Leave blank to keep the stored token.', 'orimora-sync') . '</p>';
		}
		echo '</td></tr>';

		echo '</tbody></table>';
		submit_button(__('Save connection', 'orimora-sync'), 'primary');
		echo '</form>';
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Saves the Orimora base URL + folder-share token. Nonce + capability
	 * protected; POST-redirect-GET so a refresh does not re-submit.
	 */
	public function handleSave(): void
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Insufficient permissions.', 'orimora-sync'), '', ['response' => 403]);
		}
		check_admin_referer(self::ACTION);

		$url = isset($_POST['orimora_url']) ? sanitize_text_field(wp_unslash($_POST['orimora_url'])) : '';
		$token = isset($_POST['orimora_token']) ? sanitize_text_field(wp_unslash($_POST['orimora_token'])) : '';

		Settings::storeBaseUrl($url);
		// Empty token submit = keep the existing token (so the masked field can be
		// left blank when only the URL changes).
		if ($token !== '' && !Settings::tokenIsFromConstant()) {
			Settings::storeToken($token);
		}

		wp_safe_redirect(add_query_arg(
			['page' => self::SLUG, 'orimora_conn' => 'saved'],
			admin_url('admin.php')
		));
		exit;
	}
}
