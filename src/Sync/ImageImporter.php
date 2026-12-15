<?php

declare(strict_types=1);

namespace Orimora\Sync\Sync;

use const Orimora\Sync\META_IMAGE_SRC;

defined('ABSPATH') || exit;

/**
 * Sideloads images referenced by a synced document into the WP media library so
 * content is self-hosted (no hotlinking to Orimora). Walks the post's blocks,
 * downloads each external `core/image` source, attaches it to the post, and
 * rewrites the block to the local attachment (id + URL + wp-image-N class).
 *
 * Idempotent: an image already imported (matched by its Orimora source URL in
 * attachment meta) is reused, so re-syncing a document does not re-download.
 *
 * Security: only http(s) sources are fetched. The document comes from the
 * operator-configured Orimora instance, pulled with the folder-share token, but
 * its image URLs are whatever its authors wrote and the fetch is an outbound
 * request from the WP host. So the token goes to the Orimora origin only and is
 * never carried along a redirect, and every other address passes the SSRF guard.
 * Operators can disable importing entirely via the `orimora_sync_import_images`
 * filter (falls back to hotlinking).
 */
final class ImageImporter
{
	private const MAX_IMAGE_BYTES = 15728640; // 15 MB
	private const MAX_REDIRECTS = 3;
	private const TIMEOUT = 20;
	private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

	/** Raster image types we accept → forced file extension. SVG is excluded on purpose (stored-XSS vector). */
	private const ALLOWED_MIME = [
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	];

	/**
	 * @param string $baseUrl Orimora base URL. Images on this origin are fetched with
	 *                        the folder-share token (attachments require auth) and
	 *                        without the SSRF guard (operator-trusted, like the API
	 *                        client) so a self-hosted/private Orimora works too.
	 * @param string $token   Folder-share token, sent ONLY to the Orimora origin
	 *                        (same scheme, host and port as the base URL).
	 */
	public function __construct(
		private readonly string $baseUrl = '',
		private readonly string $token = ''
	) {
	}

	public function importForPost(int $postId, string $content): string
	{
		if (!apply_filters('orimora_sync_import_images', true, $postId)) {
			return $content;
		}

		$blocks  = parse_blocks($content);
		$changed = false;
		$blocks  = $this->walk($blocks, $postId, $changed);

		return $changed ? serialize_blocks($blocks) : $content;
	}

	/**
	 * @param array<int,array<string,mixed>> $blocks
	 * @return array<int,array<string,mixed>>
	 */
	private function walk(array $blocks, int $postId, bool &$changed): array
	{
		foreach ($blocks as &$block) {
			if (($block['blockName'] ?? '') === 'core/image') {
				$this->processImageBlock($block, $postId, $changed);
			}
			if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
				$block['innerBlocks'] = $this->walk($block['innerBlocks'], $postId, $changed);
			}
		}
		unset($block);

		return $blocks;
	}

	/** @param array<string,mixed> $block */
	private function processImageBlock(array &$block, int $postId, bool &$changed): void
	{
		$html = (string) ($block['innerHTML'] ?? '');
		if (!preg_match('/<img\b[^>]*\ssrc="([^"]+)"/i', $html, $m)) {
			return;
		}
		$src = html_entity_decode($m[1], ENT_QUOTES);
		if (!preg_match('#^https?://#i', $src)) {
			return; // already local or a data URI — leave it
		}

		$attachmentId = $this->sideload($src, $postId, $this->altOf($html));
		if ($attachmentId === null) {
			return; // download/sideload failed — keep the original (hotlinked) URL
		}

		$localUrl = wp_get_attachment_url($attachmentId);
		if ($localUrl === false) {
			return;
		}

		// Rewrite the inner markup: swap the URL, tag the <img> with wp-image-N.
		$rewritten = str_replace($m[1], esc_url($localUrl), $html);
		$rewritten = preg_replace('/<img\b/', '<img class="wp-image-' . $attachmentId . '"', $rewritten, 1);

		$block['innerHTML']    = $rewritten;
		$block['innerContent'] = [$rewritten];
		$attrs                 = is_array($block['attrs'] ?? null) ? $block['attrs'] : [];
		$attrs['id']           = $attachmentId;
		$block['attrs']        = $attrs;
		$changed               = true;
	}

	private function altOf(string $html): string
	{
		return preg_match('/<img\b[^>]*\salt="([^"]*)"/i', $html, $m)
			? html_entity_decode($m[1], ENT_QUOTES)
			: '';
	}

	/** Downloads + attaches the image, or returns an already-imported attachment id. */
	private function sideload(string $url, int $postId, string $alt): ?int
	{
		$existing = $this->findBySource($url);
		if ($existing !== null) {
			return $existing;
		}

		$response = $this->fetch($url);
		if ($response === null) {
			return null;
		}

		// MIME allowlist (M-5): trust the response Content-Type, not the URL
		// extension; reject SVG and anything non-raster.
		$contentType = strtok((string) wp_remote_retrieve_header($response, 'content-type'), ';');
		$mime        = strtolower(trim((string) $contentType));
		$ext         = self::ALLOWED_MIME[$mime] ?? null;
		if ($ext === null) {
			return null;
		}

		$body = wp_remote_retrieve_body($response);
		if (!self::isAcceptableSize(strlen($body))) {
			return null;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam();
		if (!$tmp) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if (file_put_contents($tmp, $body) === false) {
			wp_delete_file($tmp);
			return null;
		}

		// Filename extension is forced from the validated MIME, never the URL.
		$fileArray    = ['name' => $this->filenameFor($url, $ext), 'tmp_name' => $tmp];
		$attachmentId = media_handle_sideload($fileArray, $postId, $alt, ['test_form' => false]);

		if (is_wp_error($attachmentId)) {
			wp_delete_file($tmp);
			return null;
		}

		update_post_meta($attachmentId, META_IMAGE_SRC, $url);
		if ($alt !== '') {
			update_post_meta($attachmentId, '_wp_attachment_image_alt', $alt);
		}

		return (int) $attachmentId;
	}

	/**
	 * True for a body that is non-empty and provably complete. The download is cut
	 * off at MAX_IMAGE_BYTES (`limit_response_size`), so a body of exactly that
	 * length may be a truncated larger file — it is rejected along with anything
	 * longer.
	 */
	public static function isAcceptableSize(int $bytes): bool
	{
		return $bytes > 0 && $bytes < self::MAX_IMAGE_BYTES;
	}

	/**
	 * Fetches the image. On the operator-configured Orimora origin the attachment
	 * requires auth, so the folder-share token is sent and the origin is trusted
	 * for outbound (no SSRF guard — same as the API client, and so a
	 * private/self-hosted Orimora works). Every other address keeps the SSRF guard
	 * and never sees the token.
	 *
	 * Redirects are followed by hand so that rule holds for every hop: a request
	 * carrying the token never follows a redirect itself (WordPress would resend
	 * the Authorization header to the new host), and each target is classified
	 * again — the token only ever travels to the Orimora origin.
	 *
	 * @return array<string,mixed>|null the WP HTTP response, or null on any failure
	 */
	private function fetch(string $url): ?array
	{
		for ($redirectsLeft = self::MAX_REDIRECTS; $redirectsLeft >= 0; $redirectsLeft--) {
			if (!$this->isOrimoraOrigin($url)) {
				return $this->fetchForeign($url, $redirectsLeft);
			}

			$args = [
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_IMAGE_BYTES,
			];
			if ($this->token !== '') {
				$args['headers'] = ['Authorization' => 'Bearer ' . $this->token];
			}
			$response = wp_remote_get($url, $args);
			if (is_wp_error($response)) {
				return null;
			}

			$status = (int) wp_remote_retrieve_response_code($response);
			if ($status === 200) {
				return $response;
			}
			if (!in_array($status, self::REDIRECT_STATUSES, true)) {
				return null;
			}

			$location = wp_remote_retrieve_header($response, 'location');
			$location = is_array($location) ? (string) reset($location) : (string) $location;
			if ($location === '') {
				return null;
			}
			$url = \WP_Http::make_absolute_url($location, $url);
			if (!preg_match('#^https?://#i', $url)) {
				return null;
			}
		}

		return null; // too many redirects
	}

	/**
	 * Fetches from an address that is not the Orimora origin: no token, and the
	 * SSRF guard (H-1) on the URL and on every redirect target — it rejects
	 * private/loopback/link-local hosts and odd ports; `wp_safe_remote_get`
	 * re-validates redirect targets too.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetchForeign(string $url, int $redirects): ?array
	{
		if (!wp_http_validate_url($url)) {
			return null;
		}

		$response = wp_safe_remote_get($url, [
			'timeout'             => self::TIMEOUT,
			'redirection'         => $redirects,
			'limit_response_size' => self::MAX_IMAGE_BYTES,
		]);

		if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
			return null;
		}

		return $response;
	}

	/** True when the URL is on the configured Orimora origin (scheme + host + port). */
	private function isOrimoraOrigin(string $url): bool
	{
		$origin = self::originOf($this->baseUrl);

		return $origin !== null && $origin === self::originOf($url);
	}

	/**
	 * `scheme://host:port` of an http(s) URL, lower-cased and with the scheme's
	 * default port filled in; null for anything else. Comparing origins rather
	 * than host names keeps the token off a plain-http variant of an https
	 * Orimora and off another service on a different port of the same host.
	 *
	 * A URL with credentials (`user@host`), a backslash, whitespace or a control
	 * character has no origin here: those are the shapes URL parsers disagree on,
	 * and the token must not depend on this parser and the HTTP transport reading
	 * the host the same way.
	 */
	public static function originOf(string $url): ?string
	{
		if (preg_match('/[\\\\\s\x00-\x1f\x7f]/', $url)) {
			return null;
		}
		$parts = wp_parse_url($url);
		if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
			return null;
		}

		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$host   = strtolower((string) ($parts['host'] ?? ''));
		if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
			return null;
		}
		$port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

		return $scheme . '://' . $host . ':' . $port;
	}

	private function findBySource(string $url): ?int
	{
		$existing = get_posts([
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'meta_key'       => META_IMAGE_SRC,
			'meta_value'     => $url,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]);

		return $existing ? (int) $existing[0] : null;
	}

	private function filenameFor(string $url, string $ext): string
	{
		$path = (string) wp_parse_url($url, PHP_URL_PATH);
		$base = sanitize_file_name(pathinfo(basename($path), PATHINFO_FILENAME));
		if ($base === '') {
			$base = 'orimora-image';
		}

		return $base . '.' . $ext;
	}
}
