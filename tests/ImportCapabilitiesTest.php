<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

require_once __DIR__ . '/Support/wp-stubs.php';

use Orimora\Sync\Sync\DocumentUpserter;
use Orimora\Sync\Sync\ImportPolicy;
use Orimora\Sync\Tests\Support\FakeWp;
use PHPUnit\Framework\TestCase;

/**
 * The import must never do more than the importing user may do in WordPress
 * itself: the mapping (set by an administrator) names a post type and a status,
 * but whoever presses "Import" needs the matching capabilities. These tests pin
 * the privilege-escalation fix — a Contributor could publish content and
 * overwrite other users' posts through the import.
 */
final class ImportCapabilitiesTest extends TestCase
{
	private const CONTRIBUTOR = 7;
	private const EDITOR = 3;

	protected function setUp(): void
	{
		FakeWp::reset();
		FakeWp::registerPostType('post', 'posts');
		FakeWp::registerPostType('page', 'pages');
		// Keep the image sideloader out of these tests (it has its own).
		FakeWp::$filters['orimora_sync_import_images'] = false;
	}

	/** @param array<string,string> $fallback */
	private function mapTo(array $fallback): void
	{
		FakeWp::$options['orimora_sync_settings'] = ['fallback' => $fallback, 'mappings' => []];
	}

	private function asContributor(): DocumentUpserter
	{
		FakeWp::actAs(self::CONTRIBUTOR, ['edit_posts']);

		return new DocumentUpserter(ImportPolicy::forCurrentUser());
	}

	private function asEditor(): DocumentUpserter
	{
		FakeWp::actAs(self::EDITOR, [
			'edit_posts',
			'publish_posts',
			'edit_pages',
			'publish_pages',
			'upload_files',
		]);

		return new DocumentUpserter(ImportPolicy::forCurrentUser());
	}

	// ── Create ──────────────────────────────────────────────────────────────

	public function testContributorCannotPublishThroughTheMapping(): void
	{
		$this->mapTo(['post_type' => 'post', 'status' => 'publish']);

		$result = $this->asContributor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertCount(1, FakeWp::$inserted);
		self::assertSame('pending', FakeWp::$inserted[0]['post_status']);
		self::assertSame(self::CONTRIBUTOR, FakeWp::$inserted[0]['post_author']);
		self::assertSame(DocumentUpserter::OUTCOME_CREATED, $result['outcome']);
		self::assertTrue($result['statusDowngraded']);
	}

	public function testContributorCannotCreatePrivatePostsThroughTheMapping(): void
	{
		$this->mapTo(['post_type' => 'post', 'status' => 'private']);

		$result = $this->asContributor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertSame('pending', FakeWp::$inserted[0]['post_status']);
		self::assertTrue($result['statusDowngraded']);
	}

	public function testContributorKeepsDraftAndPendingUnchanged(): void
	{
		foreach (['draft', 'pending'] as $status) {
			FakeWp::$inserted = [];
			$this->mapTo(['post_type' => 'post', 'status' => $status]);

			$result = $this->asContributor()->import(['id' => 'doc-' . $status, 'title' => 'T']);

			self::assertSame($status, FakeWp::$inserted[0]['post_status']);
			self::assertFalse($result['statusDowngraded']);
		}
	}

	public function testUserWithPublishCapabilityGetsTheMappedStatus(): void
	{
		$this->mapTo(['post_type' => 'post', 'status' => 'publish']);

		$result = $this->asEditor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertSame('publish', FakeWp::$inserted[0]['post_status']);
		self::assertFalse($result['statusDowngraded']);
	}

	public function testRefusesToCreateAPostTypeTheUserMayNotCreate(): void
	{
		// A Contributor has edit_posts but not edit_pages.
		$this->mapTo(['post_type' => 'page', 'status' => 'draft']);

		$result = $this->asContributor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertSame([], FakeWp::$inserted);
		self::assertSame([], FakeWp::$meta);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $result['outcome']);
		self::assertNull($result['postId']);
	}

	public function testRefusesWhenCreatePostsIsWithheldEvenWithEditPosts(): void
	{
		// A post type may grant editing but withhold creation (create_posts).
		FakeWp::$postTypes['post']->cap->create_posts = 'create_posts';
		$this->mapTo(['post_type' => 'post', 'status' => 'draft']);

		$result = $this->asContributor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertSame([], FakeWp::$inserted);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $result['outcome']);
	}

	public function testRefusesAnUnregisteredPostType(): void
	{
		$this->mapTo(['post_type' => 'does_not_exist', 'status' => 'draft']);

		$result = $this->asEditor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertSame([], FakeWp::$inserted);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $result['outcome']);
	}

	public function testUnknownMappedStatusFallsBackToDraft(): void
	{
		// The mapping option is not status-whitelisted when saved; a value such as
		// "future" or "trash" must not reach wp_insert_post.
		foreach (['future', 'trash', 'inherit', 'auto-draft', ''] as $status) {
			FakeWp::$inserted = [];
			$this->mapTo(['post_type' => 'post', 'status' => $status]);

			$result = $this->asEditor()->import(['id' => 'doc-x', 'title' => 'T']);

			self::assertSame('draft', FakeWp::$inserted[0]['post_status']);
			self::assertFalse($result['statusDowngraded']);
		}
	}

	// ── Re-import ───────────────────────────────────────────────────────────

	public function testReimportSkipsAPostTheUserMayNotEdit(): void
	{
		FakeWp::$existing['doc-1'] = 42; // someone else's post
		$upserter = $this->asContributor();

		$result = $upserter->import(['id' => 'doc-1', 'title' => 'Overwritten', 'updatedAt' => 'now']);

		self::assertSame([], FakeWp::$updated);
		self::assertSame([], FakeWp::$inserted);
		self::assertSame([], FakeWp::$meta);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $result['outcome']);
	}

	public function testReimportUpdatesAPostTheUserMayEdit(): void
	{
		FakeWp::$existing['doc-1'] = 42;
		FakeWp::actAs(self::CONTRIBUTOR, ['edit_posts', 'edit_post:42']);
		$upserter = new DocumentUpserter(ImportPolicy::forCurrentUser());

		$result = $upserter->import(['id' => 'doc-1', 'title' => 'New title']);

		self::assertCount(1, FakeWp::$updated);
		self::assertSame(42, FakeWp::$updated[0]['ID']);
		self::assertSame('New title', FakeWp::$updated[0]['post_title']);
		self::assertSame(DocumentUpserter::OUTCOME_UPDATED, $result['outcome']);
	}

	public function testReimportPermissionIsCheckedPerPost(): void
	{
		FakeWp::$existing = ['doc-own' => 42, 'doc-foreign' => 43];
		FakeWp::actAs(self::CONTRIBUTOR, ['edit_posts', 'edit_post:42']);
		$upserter = new DocumentUpserter(ImportPolicy::forCurrentUser());

		$own = $upserter->import(['id' => 'doc-own', 'title' => 'A']);
		$foreign = $upserter->import(['id' => 'doc-foreign', 'title' => 'B']);

		self::assertSame(DocumentUpserter::OUTCOME_UPDATED, $own['outcome']);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $foreign['outcome']);
		self::assertSame([42], array_column(FakeWp::$updated, 'ID'));
	}

	public function testReimportNeverTouchesStatusTypeSlugOrAuthor(): void
	{
		FakeWp::$existing['doc-1'] = 42;
		$this->mapTo(['post_type' => 'page', 'status' => 'publish']);
		FakeWp::actAs(self::EDITOR, ['edit_posts', 'publish_posts', 'edit_post:42']);
		$upserter = new DocumentUpserter(ImportPolicy::forCurrentUser());

		$upserter->import(['id' => 'doc-1', 'title' => 'T', 'slug' => 'new-slug']);

		foreach (FakeWp::$updated as $payload) {
			self::assertSame([], array_diff(array_keys($payload), ['ID', 'post_title', 'post_content']));
		}
	}

	// ── No user (cron, WP-CLI, any non-interactive caller) ──────────────────

	public function testWithoutAUserNothingIsImported(): void
	{
		FakeWp::$existing['doc-old'] = 42;
		// Even if a capability lookup were to answer yes for "user 0" (a plugin
		// filtering user_has_cap, say), the policy itself refuses.
		FakeWp::$caps = ['edit_posts' => true, 'publish_posts' => true, 'edit_post:42' => true];
		$upserter = new DocumentUpserter(ImportPolicy::forCurrentUser());

		$created = $upserter->import(['id' => 'doc-new', 'title' => 'T']);
		$updated = $upserter->import(['id' => 'doc-old', 'title' => 'T']);

		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $created['outcome']);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $updated['outcome']);
		self::assertSame([], FakeWp::$inserted);
		self::assertSame([], FakeWp::$updated);
	}

	public function testANonInteractiveCallerNamesTheUserItActsFor(): void
	{
		$this->mapTo(['post_type' => 'post', 'status' => 'publish']);
		FakeWp::actAs(self::EDITOR, ['edit_posts', 'publish_posts']);
		FakeWp::$userId = 0; // nobody is logged in

		$unattended = (new DocumentUpserter(ImportPolicy::forCurrentUser()))->import(['id' => 'doc-1', 'title' => 'T']);
		self::assertSame(DocumentUpserter::OUTCOME_DENIED, $unattended['outcome']);

		$result = (new DocumentUpserter(ImportPolicy::forUser(self::EDITOR)))->import(['id' => 'doc-1', 'title' => 'T']);
		self::assertSame('publish', FakeWp::$inserted[0]['post_status']);
		self::assertSame(self::EDITOR, FakeWp::$inserted[0]['post_author']);
		self::assertSame(DocumentUpserter::OUTCOME_CREATED, $result['outcome']);

		self::assertFalse(ImportPolicy::forUser(-1)->canCreate('post'));
	}

	// ── Terms and media ─────────────────────────────────────────────────────

	public function testTermIsAssignedOnlyWithTheTaxonomysAssignCapability(): void
	{
		FakeWp::registerTaxonomy('region', 'assign_regions');
		$this->mapTo(['post_type' => 'post', 'status' => 'draft', 'taxonomy' => 'region', 'term' => 'north']);

		$denied = $this->asContributor()->import(['id' => 'doc-1', 'title' => 'T']);
		self::assertSame([], FakeWp::$terms);
		self::assertTrue($denied['termsSkipped']);

		FakeWp::actAs(self::EDITOR, ['edit_posts', 'assign_regions']);
		$allowed = (new DocumentUpserter(ImportPolicy::forCurrentUser()))->import(['id' => 'doc-2', 'title' => 'T']);
		self::assertCount(1, FakeWp::$terms);
		self::assertSame('region', FakeWp::$terms[0][2]);
		self::assertFalse($allowed['termsSkipped']);
	}

	public function testImagesAreNotSideloadedWithoutUploadFiles(): void
	{
		unset(FakeWp::$filters['orimora_sync_import_images']);
		$this->mapTo(['post_type' => 'post', 'status' => 'draft']);

		$this->asContributor()->import(['id' => 'doc-1', 'title' => 'T']);

		// The sideloader's first step is this filter — it must not even start.
		self::assertNotContains('orimora_sync_import_images', FakeWp::$appliedFilters);
	}

	public function testReportsImagesLeftRemoteWhenTheUserMayNotUpload(): void
	{
		$this->mapTo(['post_type' => 'post', 'status' => 'draft']);

		$withImage = $this->asContributor()->import([
			'id' => 'doc-1',
			'title' => 'T',
			'markdownText' => '![alt](https://images.example.test/a.png)',
		]);
		$withoutImage = $this->asContributor()->import([
			'id' => 'doc-2',
			'title' => 'T',
			'markdownText' => 'Just text.',
		]);

		self::assertTrue($withImage['mediaSkipped']);
		self::assertFalse($withoutImage['mediaSkipped']);
	}

	public function testImagesAreSideloadedWithUploadFiles(): void
	{
		unset(FakeWp::$filters['orimora_sync_import_images']);
		$this->mapTo(['post_type' => 'post', 'status' => 'draft']);

		$result = $this->asEditor()->import(['id' => 'doc-1', 'title' => 'T']);

		self::assertContains('orimora_sync_import_images', FakeWp::$appliedFilters);
		self::assertFalse($result['mediaSkipped']);
	}
}
