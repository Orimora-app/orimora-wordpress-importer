<?php

declare(strict_types=1);

namespace Orimora\Sync\Api;

use Orimora\Sync\Settings\Settings;

defined('ABSPATH') || exit;

/**
 * Read-only client for the Orimora public Pull-API, authenticated with a
 * folder-share token (`kb_…`). The plugin only ever READS — there is no inbound
 * endpoint anymore. Used by the Browse & Import admin page.
 *
 *   GET {base}/api/v1/collections                       → the shared folder(s)
 *   GET {base}/api/v1/documents?collectionId=…&format=markdown → published docs
 *
 * A folder-share token is restricted + published-only, so these calls only ever
 * surface the shared collection's published documents (no draft leak).
 */
final class OrimoraClient
{
	private const PAGE = 100;
	private const TIMEOUT = 20;
	/** Shorter timeout for read-only browse/list calls so the admin UI stays snappy. */
	private const LIST_TIMEOUT = 8;
	/** Transient TTL (seconds) for cached browse/list responses. */
	private const LIST_CACHE_TTL = 120;

	public function __construct(
		private readonly string $baseUrl,
		private readonly string $token
	) {
	}

	public static function fromSettings(): self
	{
		return new self(Settings::baseUrl(), Settings::token());
	}

	public function isConfigured(): bool
	{
		return $this->baseUrl !== '' && $this->token !== '';
	}

	/**
	 * The collections the token can see (the shared folder).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function collections(): array
	{
		return self::extractData(
			$this->get('/api/v1/collections', [], self::LIST_CACHE_TTL, self::LIST_TIMEOUT)
		);
	}

	/**
	 * Published documents of a collection (offset-paginated, all pages).
	 *
	 * `$withMarkdown` controls whether each row carries its full `markdownText`
	 * body. The browse/list view only needs id/title/updatedAt, so it omits the
	 * (potentially large) bodies; the import step requests them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function documents(string $collectionId, bool $withMarkdown = false): array
	{
		// The import step (withMarkdown) must be fresh + allow the full timeout; the
		// list view can be cached and time out sooner.
		$ttl     = $withMarkdown ? 0 : self::LIST_CACHE_TTL;
		$timeout = $withMarkdown ? self::TIMEOUT : self::LIST_TIMEOUT;

		$docs   = [];
		$offset = 0;
		do {
			$query = [
				'collectionId' => $collectionId,
				'limit'        => (string) self::PAGE,
				'offset'       => (string) $offset,
			];
			if ($withMarkdown) {
				$query['format'] = 'markdown';
			}
			$decoded = $this->get('/api/v1/documents', $query, $ttl, $timeout);
			$page  = self::extractData($decoded);
			$docs  = array_merge($docs, $page);
			$total = is_int($decoded['total'] ?? null) ? (int) $decoded['total'] : count($docs);
			$offset += self::PAGE;
		} while (count($docs) < $total && count($page) > 0);

		return $docs;
	}

	/**
	 * GET a JSON endpoint. Throws on transport error, non-2xx (a redirect
	 * included — it is never followed), or invalid JSON.
	 *
	 * `$cacheTtl > 0` serves/stores the decoded body in a transient (read-only
	 * browse calls). The cache key folds in the base URL + token, so a connection
	 * change naturally bypasses stale entries (the token is hashed into the key,
	 * never stored). `$timeout` overrides the default request timeout.
	 *
	 * @param array<string,string> $query
	 * @return array<string,mixed>
	 */
	private function get(string $path, array $query = [], int $cacheTtl = 0, int $timeout = self::TIMEOUT): array
	{
		if (!$this->isConfigured()) {
			throw new \RuntimeException(__('Orimora connection is not configured.', 'orimora-sync'));
		}

		$url = $this->baseUrl . $path;
		if ($query !== []) {
			$url .= '?' . http_build_query($query);
		}

		$cacheKey = '';
		if ($cacheTtl > 0) {
			$cacheKey = 'orimora_sync_c_' . md5($this->baseUrl . '|' . $this->token . '|' . $url);
			$cached = get_transient($cacheKey);
			if (is_array($cached)) {
				return $cached;
			}
		}

		// The request carries the token, so it must not follow redirects: WordPress
		// would resend the Authorization header to wherever the redirect points.
		$res = wp_remote_get($url, [
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => [
				'Authorization' => 'Bearer ' . $this->token,
				'Accept'        => 'application/json',
			],
		]);

		if (is_wp_error($res)) {
			throw new \RuntimeException($res->get_error_message());
		}

		$status = (int) wp_remote_retrieve_response_code($res);
		$body   = (string) wp_remote_retrieve_body($res);

		if ($status === 401 || $status === 403) {
			throw new \RuntimeException(
				__('Orimora rejected the token (check the folder-share token).', 'orimora-sync')
			);
		}
		if ($status >= 300 && $status < 400) {
			throw new \RuntimeException(
				__('Orimora answered with a redirect. Enter the address Orimora is finally reached at (including https://) as the Orimora URL — the token is not sent along a redirect.', 'orimora-sync')
			);
		}
		if ($status < 200 || $status >= 300) {
			throw new \RuntimeException(
				sprintf(__('Orimora request failed (HTTP %d).', 'orimora-sync'), $status)
			);
		}

		$decoded = self::decodeBody($body);
		if ($cacheTtl > 0) {
			set_transient($cacheKey, $decoded, $cacheTtl);
		}

		return $decoded;
	}

	/**
	 * Decodes a JSON response body to an associative array. WP-free (unit-tested).
	 *
	 * @return array<string,mixed>
	 */
	public static function decodeBody(string $body): array
	{
		$decoded = json_decode($body, true);
		if (!is_array($decoded)) {
			throw new \RuntimeException('Invalid JSON response from Orimora');
		}

		return $decoded;
	}

	/**
	 * Pulls the `data` array out of a decoded Pull-API response. WP-free (unit-tested).
	 *
	 * @param array<string,mixed> $decoded
	 * @return array<int,array<string,mixed>>
	 */
	public static function extractData(array $decoded): array
	{
		$data = $decoded['data'] ?? null;
		if (!is_array($data)) {
			return [];
		}

		// Keep only object rows (defensive against unexpected shapes).
		return array_values(array_filter($data, 'is_array'));
	}
}
