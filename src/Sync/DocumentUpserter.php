<?php

declare(strict_types=1);

namespace Orimora\Sync\Sync;

use Orimora\Sync\Content\MarkdownToBlocks;
use Orimora\Sync\Settings\Settings;
use WP_Query;

use const Orimora\Sync\META_ID;
use const Orimora\Sync\META_UPDATED;

defined('ABSPATH') || exit;

/**
 * Imports a WordPress post from an Orimora folder-pull document.
 *
 * Field-ownership contract (design §4): **Orimora owns title + body**; the **CMS
 * owns** slug, publish-status, SEO, image tweaks. So:
 *   - CREATE: title + body + initial slug + `draft` status (per mapping).
 *   - RE-IMPORT: title + body ONLY — status/slug/post_type/taxonomy are left
 *     untouched (the editor owns them after the first import).
 *
 * Identity = the Orimora document id in post-meta `_orimora_id`; the stored
 * `_orimora_updated_at` drives the on-demand "newer version available" check.
 */
final class DocumentUpserter
{
	/**
	 * @param array<string,mixed> $document a document object from /api/v1/documents (markdown)
	 * @return array{postId:int, created:bool}
	 */
	public function import(array $document): array
	{
		$orimoraId = (string) ($document['id'] ?? '');
		if ($orimoraId === '') {
			throw new \InvalidArgumentException('document.id is required');
		}

		$existingId = $this->findExisting($orimoraId);
		$updatedAt  = self::updatedAtOf($document);
		$created    = $existingId === null;

		// Folder-pull serves the body as `markdownText`; tolerate `content` too.
		$markdown = '';
		if (is_string($document['markdownText'] ?? null)) {
			$markdown = (string) $document['markdownText'];
		} elseif (is_string($document['content'] ?? null)) {
			$markdown = (string) $document['content'];
		}
		$blocks = (new MarkdownToBlocks(Settings::baseUrl()))->convert($markdown);

		if ($created) {
			// The v1 API has no collection slug and keys the id as `collectionId`
			// (camelCase). Match by id — which is what the mapping editor stores.
			$mapping = Settings::mappingFor(null, self::collectionIdOf($document));
			$postId = $this->insertPost($document, $blocks, $mapping);
			$this->applyTaxonomy($postId, $mapping);
		} else {
			// Re-import: ONLY Orimora-owned fields. Never touch status/slug/type —
			// the editor owns those after import (field-ownership contract).
			$postId = $this->updateOwnedFields((int) $existingId, $document, $blocks);
		}

		update_post_meta($postId, META_ID, $orimoraId);
		if ($updatedAt !== '') {
			update_post_meta($postId, META_UPDATED, $updatedAt);
		}

		// Sideload images now that the post (attachment parent) exists. The importer
		// needs the connection: Orimora attachments require the folder-share token.
		$withMedia = (new ImageImporter(Settings::baseUrl(), Settings::token()))
			->importForPost($postId, $blocks);
		if ($withMedia !== $blocks) {
			wp_update_post(['ID' => $postId, 'post_content' => $withMedia]);
		}

		return ['postId' => $postId, 'created' => $created];
	}

	/**
	 * The owning collection id of a v1 document. The API keys it as `collectionId`
	 * (Drizzle camelCase); a snake_case fallback keeps us robust to API shape
	 * changes. WP-free, so it is unit-testable.
	 *
	 * @param array<string,mixed> $document
	 */
	public static function collectionIdOf(array $document): ?string
	{
		foreach (['collectionId', 'collection_id'] as $key) {
			if (isset($document[$key]) && (string) $document[$key] !== '') {
				return (string) $document[$key];
			}
		}
		return null;
	}

	/**
	 * The document's update marker (drives "newer version available"). The API
	 * keys it as `updatedAt` (camelCase); snake_case fallback for robustness.
	 *
	 * @param array<string,mixed> $document
	 */
	public static function updatedAtOf(array $document): string
	{
		foreach (['updatedAt', 'updated_at'] as $key) {
			if (isset($document[$key]) && (string) $document[$key] !== '') {
				return (string) $document[$key];
			}
		}
		return '';
	}

	/**
	 * @param array<string,mixed> $document
	 * @param array<string,string> $mapping
	 */
	private function insertPost(array $document, string $blocks, array $mapping): int
	{
		$result = wp_insert_post([
			'post_title'   => (string) ($document['title'] ?? '(untitled)'),
			'post_name'    => (string) ($document['slug'] ?? ''),
			'post_content' => $blocks,
			'post_type'    => (string) ($mapping['post_type'] ?? 'post'),
			'post_status'  => (string) ($mapping['status'] ?? 'draft'),
		], true);

		if (is_wp_error($result)) {
			throw new \RuntimeException($result->get_error_message());
		}

		return (int) $result;
	}

	/** @param array<string,mixed> $document */
	private function updateOwnedFields(int $postId, array $document, string $blocks): int
	{
		$result = wp_update_post([
			'ID'           => $postId,
			'post_title'   => (string) ($document['title'] ?? '(untitled)'),
			'post_content' => $blocks,
		], true);

		if (is_wp_error($result)) {
			throw new \RuntimeException($result->get_error_message());
		}

		return (int) $result;
	}

	/** The WP post previously imported for this Orimora id, or null. */
	public function findExisting(string $orimoraId): ?int
	{
		$query = new WP_Query([
			'post_type'      => 'any',
			'post_status'    => 'any',
			'meta_key'       => META_ID,
			'meta_value'     => $orimoraId,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]);

		$id = $query->posts[0] ?? null;

		return $id !== null ? (int) $id : null;
	}

	/** @param array<string,string> $mapping */
	private function applyTaxonomy(int $postId, array $mapping): void
	{
		$taxonomy = (string) ($mapping['taxonomy'] ?? '');
		$term     = (string) ($mapping['term'] ?? '');

		if ($taxonomy !== '' && $term !== '' && taxonomy_exists($taxonomy)) {
			wp_set_object_terms($postId, $term, $taxonomy, false);
		}
	}
}
