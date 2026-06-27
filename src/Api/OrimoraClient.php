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
		return self::extractData($this->get('/api/v1/collections'));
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
			$decoded = $this->get('/api/v1/documents', $query);
			$page  = self::extractData($decoded);
			$docs  = array_merge($docs, $page);
			$total = is_int($decoded['total'] ?? null) ? (int) $decoded['total'] : count($docs);
			$offset += self::PAGE;
		} while (count($docs) < $total && count($page) > 0);

		return $docs;
	}

	/**
	 * GET a JSON endpoint. Throws on transport error, non-2xx, or invalid JSON.
	 *
	 * @param array<string,string> $query
	 * @return array<string,mixed>
	 */
	private function get(string $path, array $query = []): array
	{
		if (!$this->isConfigured()) {
			throw new \RuntimeException(__('Orimora connection is not configured.', 'orimora-sync'));
		}

		$url = $this->baseUrl . $path;
		if ($query !== []) {
			$url .= '?' . http_build_query($query);
		}

		$res = wp_remote_get($url, [
			'timeout' => self::TIMEOUT,
			'headers' => [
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
		if ($status < 200 || $status >= 300) {
			throw new \RuntimeException(
				sprintf(__('Orimora request failed (HTTP %d).', 'orimora-sync'), $status)
			);
		}

		return self::decodeBody($body);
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
