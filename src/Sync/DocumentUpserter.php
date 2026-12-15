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
 *   - CREATE: title + body + initial slug + the mapped status.
 *   - RE-IMPORT: title + body ONLY — status/slug/post_type/taxonomy are left
 *     untouched (the editor owns them after the first import).
 *
 * Every write is first cleared with the {@see ImportPolicy} of the user the
 * import runs for: `wp_insert_post` / `wp_update_post` check no capabilities, so
 * without that an import would do whatever the mapping says for anyone who can
 * reach the import page.
 *
 * Identity = the Orimora document id in post-meta `_orimora_id`; the stored
 * `_orimora_updated_at` drives the on-demand "newer version available" check.
 */
final class DocumentUpserter
{
	public const OUTCOME_CREATED = 'created';
	public const OUTCOME_UPDATED = 'updated';
	/** The user may not create the mapped post type / edit the existing post. Nothing was written. */
	public const OUTCOME_DENIED = 'denied';

	public function __construct(private readonly ImportPolicy $policy)
	{
	}

	/**
	 * @param array<string,mixed> $document a document object from /api/v1/documents (markdown)
	 * @return array{postId:int|null, outcome:string, statusDowngraded:bool, termsSkipped:bool, mediaSkipped:bool}
	 *         `statusDowngraded`: created as "pending" because the user may not publish the mapped type.
	 *         `termsSkipped`: created without the mapped term (no `assign_terms` on that taxonomy).
	 *         `mediaSkipped`: the body has images that stay remote (no `upload_files`).
	 */
	public function import(array $document): array
	{
		$orimoraId = (string) ($document['id'] ?? '');
		if ($orimoraId === '') {
			throw new \InvalidArgumentException('document.id is required');
		}

		$existingId = $this->findExisting($orimoraId);
		$created    = $existingId === null;

		// The v1 API has no collection slug and keys the id as `collectionId`
		// (camelCase). Match by id — which is what the mapping editor stores.
		$mapping  = Settings::mappingFor(null, self::collectionIdOf($document));
		$postType = (string) ($mapping['post_type'] ?? 'post');

		// Authorize before anything is written.
		$allowed = $created
			? $this->policy->canCreate($postType)
			: $this->policy->canUpdate((int) $existingId);
		if (!$allowed) {
			return self::result(null, self::OUTCOME_DENIED);
		}

		// Folder-pull serves the body as `markdownText`; tolerate `content` too.
		$markdown = '';
		if (is_string($document['markdownText'] ?? null)) {
			$markdown = (string) $document['markdownText'];
		} elseif (is_string($document['content'] ?? null)) {
			$markdown = (string) $document['content'];
		}
		$blocks = (new MarkdownToBlocks(Settings::baseUrl()))->convert($markdown);

		$statusDowngraded = false;
		$termsSkipped     = false;

		if ($created) {
			$mappedStatus     = ImportPolicy::normalizeStatus((string) ($mapping['status'] ?? ''));
			$status           = $this->policy->statusForCreate($postType, $mappedStatus);
			$statusDowngraded = $status !== $mappedStatus;
			$postId           = $this->insertPost($document, $blocks, $postType, $status);
			$termsSkipped     = !$this->applyTaxonomy($postId, $mapping);
		} else {
			// Re-import: ONLY Orimora-owned fields. Never touch status/slug/type —
			// the editor owns those after import (field-ownership contract).
			$postId = $this->updateOwnedFields((int) $existingId, $document, $blocks);
		}

		update_post_meta($postId, META_ID, $orimoraId);
		$updatedAt = self::updatedAtOf($document);
		if ($updatedAt !== '') {
			update_post_meta($postId, META_UPDATED, $updatedAt);
		}

		$mediaSkipped = !$this->importImages($postId, $blocks);

		return self::result(
			$postId,
			$created ? self::OUTCOME_CREATED : self::OUTCOME_UPDATED,
			$statusDowngraded,
			$termsSkipped,
			$mediaSkipped
		);
	}

	/**
	 * @return array{postId:int|null, outcome:string, statusDowngraded:bool, termsSkipped:bool, mediaSkipped:bool}
	 */
	private static function result(
		?int $postId,
		string $outcome,
		bool $statusDowngraded = false,
		bool $termsSkipped = false,
		bool $mediaSkipped = false
	): array {
		return [
			'postId'           => $postId,
			'outcome'          => $outcome,
			'statusDowngraded' => $statusDowngraded,
			'termsSkipped'     => $termsSkipped,
			'mediaSkipped'     => $mediaSkipped,
		];
	}

	/**
	 * Sideloads the body's images into the media library now that the post (the
	 * attachment parent) exists. Adding files to the library needs `upload_files`;
	 * without it the images keep their remote URL.
	 *
	 * @return bool false when the body has images that had to stay remote for that reason
	 */
	private function importImages(int $postId, string $blocks): bool
	{
		if (!$this->policy->canUploadMedia()) {
			return !str_contains($blocks, '<!-- wp:image');
		}

		// The importer needs the connection: Orimora attachments require the
		// folder-share token.
		$withMedia = (new ImageImporter(Settings::baseUrl(), Settings::token()))
			->importForPost($postId, $blocks);
		if ($withMedia !== $blocks) {
			wp_update_post(['ID' => $postId, 'post_content' => $withMedia]);
		}

		return true;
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
	 * @param string $status already cleared by the policy for this user and post type
	 */
	private function insertPost(array $document, string $blocks, string $postType, string $status): int
	{
		$result = wp_insert_post([
			'post_title'   => (string) ($document['title'] ?? '(untitled)'),
			'post_name'    => (string) ($document['slug'] ?? ''),
			'post_content' => $blocks,
			'post_type'    => $postType,
			'post_status'  => $status,
			// The user the import was authorized for — not whoever happens to be
			// (or not be) logged in when a non-interactive caller runs it.
			'post_author'  => $this->policy->userId(),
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

	/**
	 * Assigns the mapped term, if the mapping names one.
	 *
	 * @param array<string,string> $mapping
	 * @return bool false when a term is mapped but the user may not assign terms of that taxonomy
	 */
	private function applyTaxonomy(int $postId, array $mapping): bool
	{
		$taxonomy = (string) ($mapping['taxonomy'] ?? '');
		$term     = (string) ($mapping['term'] ?? '');

		if ($taxonomy === '' || $term === '' || !taxonomy_exists($taxonomy)) {
			return true;
		}
		if (!$this->policy->canAssignTerms($taxonomy)) {
			return false;
		}

		wp_set_object_terms($postId, $term, $taxonomy, false);

		return true;
	}
}
