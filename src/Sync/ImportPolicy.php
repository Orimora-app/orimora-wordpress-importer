<?php

declare(strict_types=1);

namespace Orimora\Sync\Sync;

defined('ABSPATH') || exit;

/**
 * What one WordPress user may do through an import.
 *
 * The mapping names a post type, a status and a term, and only an administrator
 * can change it. But the import runs for whoever presses the button, and
 * `wp_insert_post` / `wp_update_post` check no capabilities themselves. So every
 * write the importer makes is first asked here, against the capabilities of the
 * user it runs for — the same ones WordPress's own editor would require.
 *
 * There is always a named user. A caller without a logged-in user (cron, WP-CLI,
 * any future scheduled sync) gets a policy that refuses everything from
 * `forCurrentUser()`; it has to say whom it acts for with `forUser()`.
 */
final class ImportPolicy
{
	/** The statuses a mapping may ask for; anything else is imported as a draft. */
	private const MAPPABLE_STATUSES = ['draft', 'pending', 'publish', 'private'];

	/** Statuses that need the post type's `publish_posts` capability. */
	private const PUBLISHING_STATUSES = ['publish', 'private'];

	private const DEFAULT_STATUS = 'draft';

	/**
	 * What a user without `publish_posts` gets instead of a publishing status.
	 * This is what WordPress does itself when such a user saves a post as
	 * "publish" in the editor (`_wp_translate_postdata()`): it becomes "pending".
	 */
	private const UNPRIVILEGED_STATUS = 'pending';

	private function __construct(private readonly int $userId)
	{
	}

	/** The policy of the logged-in user; refuses everything when nobody is logged in. */
	public static function forCurrentUser(): self
	{
		return new self((int) get_current_user_id());
	}

	/** The policy of a named user, for callers that run without a logged-in user. */
	public static function forUser(int $userId): self
	{
		return new self($userId);
	}

	/** The user this policy speaks for (0 = nobody); the author of what the import creates. */
	public function userId(): int
	{
		return $this->userId;
	}

	/** True when the user may create posts of this (registered) post type. */
	public function canCreate(string $postType): bool
	{
		$type = get_post_type_object($postType);
		if ($type === null) {
			return false;
		}

		return $this->can((string) $type->cap->edit_posts) && $this->can((string) $type->cap->create_posts);
	}

	/**
	 * The status a new post of this type gets for this user: the mapped status,
	 * or "pending" when the mapping asks for publish/private and the user may not
	 * publish posts of this type.
	 */
	public function statusForCreate(string $postType, string $mappedStatus): string
	{
		$status = self::normalizeStatus($mappedStatus);
		if (!in_array($status, self::PUBLISHING_STATUSES, true)) {
			return $status;
		}

		$type = get_post_type_object($postType);
		if ($type !== null && $this->can((string) $type->cap->publish_posts)) {
			return $status;
		}

		return self::UNPRIVILEGED_STATUS;
	}

	/** The mapped status if it is one a mapping may ask for, else "draft". */
	public static function normalizeStatus(string $mappedStatus): string
	{
		return in_array($mappedStatus, self::MAPPABLE_STATUSES, true) ? $mappedStatus : self::DEFAULT_STATUS;
	}

	/** True when the user may edit this very post (`edit_post` meta capability). */
	public function canUpdate(int $postId): bool
	{
		return $postId > 0 && $this->can('edit_post', $postId);
	}

	/** True when the user may assign terms of this taxonomy. */
	public function canAssignTerms(string $taxonomy): bool
	{
		$tax = get_taxonomy($taxonomy);
		if ($tax === false) {
			return false;
		}

		return $this->can((string) $tax->cap->assign_terms);
	}

	/** True when the user may add files to the media library. */
	public function canUploadMedia(): bool
	{
		return $this->can('upload_files');
	}

	private function can(string $capability, int ...$args): bool
	{
		// No user, no rights — decided here, not left to how a capability lookup
		// treats user 0.
		if ($this->userId <= 0) {
			return false;
		}

		return user_can($this->userId, $capability, ...$args);
	}
}
