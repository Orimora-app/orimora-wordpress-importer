<?php

declare(strict_types=1);

namespace Orimora\Sync\Settings;

use const Orimora\Sync\OPTION_KEY;
use const Orimora\Sync\URL_OPTION;
use const Orimora\Sync\TOKEN_OPTION;

defined('ABSPATH') || exit;

/**
 * Typed accessor over the plugin options.
 *
 * Connection = the Orimora base URL + a folder-share read token (`kb_…`). The
 * token is stored in its own `autoload=no` option (easy to wipe on uninstall);
 * a defined `ORIMORA_SYNC_TOKEN` / `ORIMORA_SYNC_BASE_URL` constant still wins
 * for operators who prefer to keep secrets out of the database.
 */
final class Settings
{
	private const FALLBACK_DEFAULT = [
		'post_type' => 'post',
		'status'    => 'draft',
		'taxonomy'  => '',
		'term'      => '',
	];

	/**
	 * @return array{fallback:array<string,string>, mappings:array<int,array<string,string>>}
	 */
	public static function all(): array
	{
		$stored = get_option(OPTION_KEY, []);
		$stored = is_array($stored) ? $stored : [];

		return [
			'fallback' => array_merge(
				self::FALLBACK_DEFAULT,
				is_array($stored['fallback'] ?? null) ? $stored['fallback'] : []
			),
			'mappings' => is_array($stored['mappings'] ?? null) ? array_values($stored['mappings']) : [],
		];
	}

	// ── Connection (Orimora base URL + folder-share token) ──────────────────

	/** Orimora base URL — the `ORIMORA_SYNC_BASE_URL` constant wins over the option. */
	public static function baseUrl(): string
	{
		if (defined('ORIMORA_SYNC_BASE_URL') && (string) \ORIMORA_SYNC_BASE_URL !== '') {
			return untrailingslashit((string) \ORIMORA_SYNC_BASE_URL);
		}

		return untrailingslashit((string) get_option(URL_OPTION, ''));
	}

	/** Folder-share read token — the `ORIMORA_SYNC_TOKEN` constant wins over the option. */
	public static function token(): string
	{
		if (self::tokenIsFromConstant()) {
			return (string) \ORIMORA_SYNC_TOKEN;
		}

		return (string) get_option(TOKEN_OPTION, '');
	}

	public static function tokenIsFromConstant(): bool
	{
		return defined('ORIMORA_SYNC_TOKEN') && (string) \ORIMORA_SYNC_TOKEN !== '';
	}

	/** True once both the base URL and a token are configured. */
	public static function hasConnection(): bool
	{
		return self::baseUrl() !== '' && self::token() !== '';
	}

	public static function storeBaseUrl(string $url): void
	{
		update_option(URL_OPTION, untrailingslashit(esc_url_raw($url)), false);
	}

	/** Persists the token (autoload=no — not loaded every request). */
	public static function storeToken(string $token): void
	{
		update_option(TOKEN_OPTION, $token, false);
	}

	/**
	 * Resolve the target mapping for a collection, matching on slug first, then id.
	 * Falls back to the configured default (e.g. unmapped → draft post).
	 *
	 * @return array<string,string>
	 */
	public static function mappingFor(?string $collectionSlug, ?string $collectionId): array
	{
		$all = self::all();

		foreach ($all['mappings'] as $mapping) {
			$key = (string) ($mapping['collection'] ?? '');
			if ($key === '') {
				continue;
			}
			if ($key === $collectionSlug || $key === $collectionId) {
				return array_merge($all['fallback'], $mapping);
			}
		}

		return $all['fallback'];
	}
}
