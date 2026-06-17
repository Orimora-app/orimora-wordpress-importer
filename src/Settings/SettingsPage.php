<?php

declare(strict_types=1);

namespace Orimora\Sync\Settings;

use const Orimora\Sync\OPTION_KEY;

defined('ABSPATH') || exit;

/**
 * Admin settings page (Settings → Orimora Sync): the connection to Orimora
 * (base URL + folder-share read token) and the per-collection mapping table.
 *
 * The token is NOT a Settings-API field; it is saved via a dedicated,
 * nonce-protected admin-post action into its own autoload=no option. The
 * mapping stays a compact JSON textarea for now (richer table UI later).
 */
final class SettingsPage
{
	private const GROUP                  = 'orimora_sync';
	private const PAGE_SLUG              = 'orimora-sync';
	private const SAVE_CONNECTION_ACTION = 'orimora_sync_save_connection';

	public function register(): void
	{
		add_action('admin_menu', [$this, 'addMenu']);
		add_action('admin_init', [$this, 'registerSettings']);
		add_action('admin_post_' . self::SAVE_CONNECTION_ACTION, [$this, 'handleSaveConnection']);
	}

	public function addMenu(): void
	{
		add_options_page(
			__('Orimora Sync', 'orimora-sync'),
			__('Orimora Sync', 'orimora-sync'),
			'manage_options',
			self::PAGE_SLUG,
			[$this, 'render']
		);
	}

	public function registerSettings(): void
	{
		register_setting(self::GROUP, OPTION_KEY, [
			'type'              => 'array',
			'sanitize_callback' => [$this, 'sanitize'],
			'default'           => [],
		]);
	}

	/**
	 * Saves the Orimora base URL + folder-share token. Nonce + capability
	 * protected; POST-redirect-GET so a refresh does not re-submit.
	 */
	public function handleSaveConnection(): void
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Insufficient permissions.', 'orimora-sync'), '', ['response' => 403]);
		}
		check_admin_referer(self::SAVE_CONNECTION_ACTION);

		$url   = isset($_POST['orimora_url']) ? sanitize_text_field(wp_unslash($_POST['orimora_url'])) : '';
		$token = isset($_POST['orimora_token']) ? sanitize_text_field(wp_unslash($_POST['orimora_token'])) : '';

		Settings::storeBaseUrl($url);
		// Empty token submit = leave the existing token untouched (so the masked
		// field can be left blank when only the URL changes).
		if ($token !== '' && !Settings::tokenIsFromConstant()) {
			Settings::storeToken($token);
		}

		wp_safe_redirect(add_query_arg(
			['page' => self::PAGE_SLUG, 'orimora_conn' => 'saved'],
			admin_url('options-general.php')
		));
		exit;
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public function sanitize($input): array
	{
		$out = [
			'fallback' => ['post_type' => 'post', 'status' => 'draft', 'taxonomy' => '', 'term' => ''],
			'mappings' => [],
		];

		if (!is_array($input)) {
			return $out;
		}

		foreach (['post_type', 'status', 'taxonomy', 'term'] as $key) {
			if (isset($input['fallback'][$key])) {
				$out['fallback'][$key] = sanitize_text_field((string) $input['fallback'][$key]);
			}
		}

		if (isset($input['mappings_json'])) {
			$decoded = json_decode((string) $input['mappings_json'], true);
			if (is_array($decoded)) {
				$out['mappings'] = $this->sanitizeMappings($decoded);
			}
		}

		return $out;
	}

	/**
	 * @param array<int|string,mixed> $mappings
	 * @return array<int,array<string,string>>
	 */
	private function sanitizeMappings(array $mappings): array
	{
		$clean = [];
		foreach ($mappings as $row) {
			if (!is_array($row)) {
				continue;
			}
			$entry = [];
			foreach (['collection', 'post_type', 'status', 'taxonomy', 'term'] as $key) {
				if (isset($row[$key])) {
					$entry[$key] = sanitize_text_field((string) $row[$key]);
				}
			}
			if ($entry !== []) {
				$clean[] = $entry;
			}
		}

		return $clean;
	}

	public function render(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		$settings    = Settings::all();
		$mappingJson = esc_textarea((string) wp_json_encode($settings['mappings'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__('Orimora Sync', 'orimora-sync') . '</h1>';

		$flash = isset($_GET['orimora_conn']) ? sanitize_text_field(wp_unslash($_GET['orimora_conn'])) : '';
		if ($flash === 'saved') {
			echo '<div class="notice notice-success is-dismissible"><p>'
				. esc_html__('Connection saved. Use Tools → Orimora Import to browse and import documents.', 'orimora-sync')
				. '</p></div>';
		}

		$this->renderConnectionSection();
		$this->renderMappingForm($settings, $mappingJson);

		echo '</div>';
	}

	private function renderConnectionSection(): void
	{
		echo '<h2>' . esc_html__('Orimora connection', 'orimora-sync') . '</h2>';
		echo '<p>' . esc_html__('Create a folder share in Orimora (collection menu → “Connect to a service”, target “CMS”), then paste its base URL and read token here.', 'orimora-sync') . '</p>';

		$url            = Settings::baseUrl();
		$tokenFromConst = Settings::tokenIsFromConstant();
		$hasToken       = Settings::token() !== '';

		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr(self::SAVE_CONNECTION_ACTION) . '" />';
		wp_nonce_field(self::SAVE_CONNECTION_ACTION);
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
	}

	/**
	 * @param array{fallback:array<string,string>,mappings:array<int,array<string,string>>} $settings
	 */
	private function renderMappingForm(array $settings, string $mappingJson): void
	{
		echo '<h2>' . esc_html__('Mapping', 'orimora-sync') . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields(self::GROUP);

		echo '<table class="form-table" role="presentation"><tbody>';

		$labels = [
			'post_type' => __('Fallback post type', 'orimora-sync'),
			'status'    => __('Fallback status', 'orimora-sync'),
			'taxonomy'  => __('Fallback taxonomy', 'orimora-sync'),
			'term'      => __('Fallback term', 'orimora-sync'),
		];
		foreach ($labels as $key => $label) {
			printf(
				'<tr><th scope="row"><label for="orimora-fb-%1$s">%2$s</label></th>'
				. '<td><input id="orimora-fb-%1$s" type="text" name="%3$s[fallback][%1$s]" value="%4$s" class="regular-text" /></td></tr>',
				esc_attr($key),
				esc_html($label),
				esc_attr(OPTION_KEY),
				esc_attr((string) ($settings['fallback'][$key] ?? ''))
			);
		}

		echo '<tr><th scope="row"><label for="orimora-mappings">' . esc_html__('Collection mappings (JSON)', 'orimora-sync') . '</label></th><td>';
		printf(
			'<textarea id="orimora-mappings" name="%s[mappings_json]" rows="10" class="large-text code">%s</textarea>',
			esc_attr(OPTION_KEY),
			$mappingJson
		);
		echo '<p class="description">'
			. esc_html__('Array of objects, e.g. [{"collection":"handbuch","post_type":"page","status":"draft"}]. "collection" matches collection_slug (or collection_id). Status applies only on first import (the editor owns it afterwards).', 'orimora-sync')
			. '</p>';
		echo '</td></tr>';

		echo '</tbody></table>';
		submit_button();
		echo '</form>';
	}
}
