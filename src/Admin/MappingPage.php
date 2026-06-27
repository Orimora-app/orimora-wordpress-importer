<?php

declare(strict_types=1);

namespace Orimora\Sync\Admin;

use Orimora\Sync\Api\OrimoraClient;
use Orimora\Sync\Settings\Settings;

use const Orimora\Sync\OPTION_KEY;

defined('ABSPATH') || exit;

/**
 * Orimora → Mapping (admin-only): the per-collection mapping table + the fallback
 * target for unmapped collections. Replaces the old raw-JSON textarea with a
 * row-based editor (dropdowns for collection / post type / status / taxonomy).
 *
 * Persisted via the Settings API into OPTION_KEY. Each mapping decides, per
 * Orimora collection, the WordPress post type / status / taxonomy + term used on
 * FIRST import (the editor owns those afterwards — field-ownership §4).
 */
final class MappingPage
{
	public const SLUG = 'orimora-mapping';
	private const GROUP = 'orimora_sync';

	public function registerSettings(): void
	{
		register_setting(self::GROUP, OPTION_KEY, [
			'type' => 'array',
			'sanitize_callback' => [$this, 'sanitize'],
			'default' => [],
		]);
	}

	public function render(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		$settings = Settings::all();
		$collections = $this->collections();
		$postTypes = $this->postTypeOptions();
		$statuses = $this->statusOptions();
		$taxonomies = $this->taxonomyOptions();

		echo '<div class="wrap orimora-admin">';
		echo '<h1>' . esc_html__('Orimora Mapping', 'orimora-sync') . '</h1>';

		if ($collections === null) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__('No connection yet — collections cannot be listed, so enter IDs/slugs by hand below.', 'orimora-sync'),
				esc_url(admin_url('admin.php?page=' . ConnectionPage::SLUG)),
				esc_html__('Set up the connection.', 'orimora-sync')
			);
		}

		echo '<form method="post" action="options.php">';
		settings_fields(self::GROUP);

		// ── Fallback (unmapped collections) ────────────────────────────────────
		echo '<div class="card orimora-card">';
		echo '<h2>' . esc_html__('Fallback (unmapped collections)', 'orimora-sync') . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		$fb = $settings['fallback'];
		$this->fallbackRow(__('Post type', 'orimora-sync'), 'post_type', $postTypes, (string) ($fb['post_type'] ?? 'post'));
		$this->fallbackRow(__('Status', 'orimora-sync'), 'status', $statuses, (string) ($fb['status'] ?? 'draft'));
		$this->fallbackRow(__('Taxonomy', 'orimora-sync'), 'taxonomy', $taxonomies, (string) ($fb['taxonomy'] ?? ''));
		printf(
			'<tr><th scope="row"><label for="orimora-fb-term">%s</label></th><td>'
			. '<input id="orimora-fb-term" type="text" name="%s[fallback][term]" value="%s" class="regular-text" /></td></tr>',
			esc_html__('Term', 'orimora-sync'),
			esc_attr(OPTION_KEY),
			esc_attr((string) ($fb['term'] ?? ''))
		);
		echo '</tbody></table>';
		echo '</div>';

		// ── Per-collection mappings ────────────────────────────────────────────
		echo '<div class="card orimora-card">';
		echo '<h2>' . esc_html__('Per-collection mappings', 'orimora-sync') . '</h2>';
		echo '<p class="description">' . esc_html__('Map an Orimora collection to a WordPress target. Status applies only on first import.', 'orimora-sync') . '</p>';

		echo '<table class="widefat striped orimora-map-table" id="orimora-map-table"><thead><tr>';
		echo '<th>' . esc_html__('Collection', 'orimora-sync') . '</th>';
		echo '<th>' . esc_html__('Post type', 'orimora-sync') . '</th>';
		echo '<th>' . esc_html__('Status', 'orimora-sync') . '</th>';
		echo '<th>' . esc_html__('Taxonomy', 'orimora-sync') . '</th>';
		echo '<th>' . esc_html__('Term', 'orimora-sync') . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		$rows = $settings['mappings'];
		foreach ($rows as $i => $row) {
			$this->mappingRow((string) $i, $row, $collections, $postTypes, $statuses, $taxonomies);
		}
		echo '</tbody></table>';

		printf(
			'<p><button type="button" class="button orimora-add-row">%s</button></p>',
			esc_html__('+ Add mapping', 'orimora-sync')
		);

		// Template row cloned by the admin JS (index placeholder __INDEX__).
		echo '<template id="orimora-map-row-tpl">';
		$this->mappingRow('__INDEX__', [], $collections, $postTypes, $statuses, $taxonomies);
		echo '</template>';
		echo '</div>';

		submit_button();
		echo '</form>';
		echo '</div>';
	}

	/**
	 * @param array<string,string> $options
	 */
	private function fallbackRow(string $label, string $key, array $options, string $selected): void
	{
		printf(
			'<tr><th scope="row"><label for="orimora-fb-%s">%s</label></th><td>',
			esc_attr($key),
			esc_html($label)
		);
		$this->select(
			OPTION_KEY . '[fallback][' . $key . ']',
			'orimora-fb-' . $key,
			$options,
			$selected
		);
		echo '</td></tr>';
	}

	/**
	 * @param array<string,mixed> $row
	 * @param array<string,string>|null $collections id => name, or null if unavailable
	 * @param array<string,string> $postTypes
	 * @param array<string,string> $statuses
	 * @param array<string,string> $taxonomies
	 */
	private function mappingRow(
		string $index,
		array $row,
		?array $collections,
		array $postTypes,
		array $statuses,
		array $taxonomies
	): void {
		$base = OPTION_KEY . '[mappings][' . $index . ']';
		$collection = (string) ($row['collection'] ?? '');

		echo '<tr>';

		// Collection: a dropdown when we have the list, else a free-text field.
		echo '<td>';
		if ($collections === null) {
			printf(
				'<input type="text" name="%s[collection]" value="%s" class="regular-text" placeholder="%s" />',
				esc_attr($base),
				esc_attr($collection),
				esc_attr__('collection id or slug', 'orimora-sync')
			);
		} else {
			$options = $collections;
			// Preserve a stored value that is no longer in the live list.
			if ($collection !== '' && !isset($options[$collection])) {
				$options = [$collection => $collection . ' ' . __('(not in list)', 'orimora-sync')] + $options;
			}
			$this->select($base . '[collection]', '', ['' => __('— select —', 'orimora-sync')] + $options, $collection);
		}
		echo '</td>';

		echo '<td>';
		$this->select($base . '[post_type]', '', $postTypes, (string) ($row['post_type'] ?? ''));
		echo '</td>';

		echo '<td>';
		$this->select($base . '[status]', '', $statuses, (string) ($row['status'] ?? ''));
		echo '</td>';

		echo '<td>';
		$this->select($base . '[taxonomy]', '', $taxonomies, (string) ($row['taxonomy'] ?? ''));
		echo '</td>';

		printf(
			'<td><input type="text" name="%s[term]" value="%s" class="regular-text" /></td>',
			esc_attr($base),
			esc_attr((string) ($row['term'] ?? ''))
		);

		printf(
			'<td><button type="button" class="button-link orimora-remove-row" aria-label="%s">%s</button></td>',
			esc_attr__('Remove mapping', 'orimora-sync'),
			esc_html__('Remove', 'orimora-sync')
		);

		echo '</tr>';
	}

	/**
	 * @param array<string,string> $options value => label
	 */
	private function select(string $name, string $id, array $options, string $selected): void
	{
		printf('<select name="%s"%s>', esc_attr($name), $id !== '' ? ' id="' . esc_attr($id) . '"' : '');
		foreach ($options as $value => $label) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr((string) $value),
				selected((string) $value, $selected, false),
				esc_html((string) $label)
			);
		}
		echo '</select>';
	}

	/** Live collections id => name, or null when the connection can't list them. */
	private function collections(): ?array
	{
		if (!Settings::hasConnection()) {
			return null;
		}
		try {
			$out = [];
			foreach (OrimoraClient::fromSettings()->collections() as $c) {
				$id = (string) ($c['id'] ?? '');
				if ($id !== '') {
					$out[$id] = (string) ($c['name'] ?? $id);
				}
			}
			return $out;
		} catch (\RuntimeException $e) {
			return null;
		}
	}

	/** @return array<string,string> */
	private function postTypeOptions(): array
	{
		$out = [];
		foreach (get_post_types(['public' => true], 'objects') as $pt) {
			$out[(string) $pt->name] = (string) ($pt->labels->singular_name ?? $pt->name);
		}
		return $out;
	}

	/** @return array<string,string> */
	private function statusOptions(): array
	{
		return [
			'draft' => __('Draft', 'orimora-sync'),
			'publish' => __('Published', 'orimora-sync'),
			'pending' => __('Pending review', 'orimora-sync'),
			'private' => __('Private', 'orimora-sync'),
		];
	}

	/** @return array<string,string> */
	private function taxonomyOptions(): array
	{
		$out = ['' => __('— none —', 'orimora-sync')];
		foreach (get_taxonomies(['public' => true], 'objects') as $tax) {
			$out[(string) $tax->name] = (string) ($tax->labels->singular_name ?? $tax->name);
		}
		return $out;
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

		if (isset($input['mappings']) && is_array($input['mappings'])) {
			$out['mappings'] = self::sanitizeMappingRows($input['mappings']);
		}

		return $out;
	}

	/**
	 * Whitelists + trims mapping rows; drops rows without a collection (e.g. an
	 * empty template row the user added but never filled). Pure apart from
	 * `sanitize_text_field`, so it is unit-testable.
	 *
	 * @param array<int|string,mixed> $rows
	 * @return array<int,array<string,string>>
	 */
	public static function sanitizeMappingRows(array $rows): array
	{
		$clean = [];
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$entry = [];
			foreach (['collection', 'post_type', 'status', 'taxonomy', 'term'] as $key) {
				if (isset($row[$key])) {
					$value = sanitize_text_field((string) $row[$key]);
					if ($value !== '') {
						$entry[$key] = $value;
					}
				}
			}
			// A mapping without a collection is meaningless — drop it.
			if (isset($entry['collection'])) {
				$clean[] = $entry;
			}
		}

		// $clean is built with [] so it is already a 0-indexed list.
		return $clean;
	}
}
