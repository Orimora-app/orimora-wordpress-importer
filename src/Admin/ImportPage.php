<?php

declare(strict_types=1);

namespace Orimora\Sync\Admin;

use Orimora\Sync\Api\OrimoraClient;
use Orimora\Sync\Settings\Settings;
use Orimora\Sync\Sync\DocumentUpserter;
use Orimora\Sync\Sync\ImportPolicy;

use const Orimora\Sync\META_UPDATED;

defined('ABSPATH') || exit;

/**
 * Orimora → Import: browse the shared folder's published documents and import the
 * selected ones as drafts (pull). Re-import is explicit and always warned (it
 * replaces title + body — the editor owns everything else, §4/§5).
 *
 * Capability: `edit_posts` opens the page. That alone decides nothing about a
 * single document: each one is cleared against the importing user's capabilities
 * for the mapped post type / the existing post ({@see ImportPolicy}), and what
 * was skipped or reduced for that reason is reported in the result notice. The
 * connection/token lives on the admin-only Connection page.
 */
final class ImportPage
{
	/** Top-level menu slug; also the Import sub-page slug. */
	public const SLUG = 'orimora';
	public const ACTION = 'orimora_sync_import';

	/** Result counters carried through the redirect: query arg => counter. */
	private const RESULT_ARGS = [
		'orimora_created'    => 'created',
		'orimora_updated'    => 'updated',
		'orimora_failed'     => 'failed',
		'orimora_denied'     => 'denied',
		'orimora_downgraded' => 'downgraded',
		'orimora_noterms'    => 'noterms',
		'orimora_nomedia'    => 'nomedia',
	];

	public function render(): void
	{
		if (!current_user_can('edit_posts')) {
			return;
		}

		echo '<div class="wrap orimora-admin">';
		echo '<h1>' . esc_html__('Orimora Import', 'orimora-sync') . '</h1>';

		$this->renderConnectionStatus();
		$this->renderFlash();

		if (!Settings::hasConnection()) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div></div>',
				esc_html__('No Orimora connection configured yet.', 'orimora-sync'),
				esc_url(admin_url('admin.php?page=' . ConnectionPage::SLUG)),
				esc_html__('Set it up under Orimora → Connection.', 'orimora-sync')
			);
			return;
		}

		try {
			$client = OrimoraClient::fromSettings();
			$collections = $client->collections();
		} catch (\RuntimeException $e) {
			printf('<div class="notice notice-error"><p>%s</p></div></div>', esc_html($e->getMessage()));
			return;
		}

		if ($collections === []) {
			echo '<p>' . esc_html__('The token does not expose any shared folder.', 'orimora-sync') . '</p></div>';
			return;
		}

		echo '<p>' . esc_html__('Select published documents to import as drafts. Re-importing an already-imported document replaces its title and body — your slug, status, SEO and image edits are kept.', 'orimora-sync') . '</p>';

		foreach ($collections as $collection) {
			$this->renderCollection($client, $collection);
		}

		echo '</div>';
	}

	private function renderConnectionStatus(): void
	{
		$url = Settings::baseUrl();
		echo '<div class="orimora-status">';
		if (Settings::hasConnection()) {
			printf(
				'<span class="dashicons dashicons-yes-alt"></span> %s <code>%s</code>',
				esc_html__('Connected to', 'orimora-sync'),
				esc_html($url)
			);
		} else {
			printf(
				'<span class="dashicons dashicons-warning"></span> %s',
				esc_html__('Not connected.', 'orimora-sync')
			);
		}
		if (current_user_can('manage_options')) {
			printf(
				' &middot; <a href="%s">%s</a>',
				esc_url(admin_url('admin.php?page=' . ConnectionPage::SLUG)),
				esc_html__('Connection settings', 'orimora-sync')
			);
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $collection
	 */
	private function renderCollection(OrimoraClient $client, array $collection): void
	{
		$collectionId = (string) ($collection['id'] ?? '');
		$name = (string) ($collection['name'] ?? __('(untitled folder)', 'orimora-sync'));
		if ($collectionId === '') {
			return;
		}

		try {
			$docs = $client->documents($collectionId);
		} catch (\RuntimeException $e) {
			printf('<h2>%s</h2><div class="notice notice-error inline"><p>%s</p></div>', esc_html($name), esc_html($e->getMessage()));
			return;
		}

		echo '<h2>' . esc_html($name) . '</h2>';

		if ($docs === []) {
			echo '<p>' . esc_html__('No published documents in this folder.', 'orimora-sync') . '</p>';
			return;
		}

		$upserter = new DocumentUpserter(ImportPolicy::forCurrentUser());

		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="orimora-import-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '" />';
		echo '<input type="hidden" name="collection_id" value="' . esc_attr($collectionId) . '" />';
		wp_nonce_field(self::ACTION);

		echo '<table class="widefat striped"><thead><tr>';
		echo '<td class="check-column"><input type="checkbox" class="orimora-toggle-all" /></td>';
		echo '<th>' . esc_html__('Title', 'orimora-sync') . '</th>';
		echo '<th>' . esc_html__('Status', 'orimora-sync') . '</th>';
		echo '</tr></thead><tbody>';

		foreach ($docs as $doc) {
			$id = (string) ($doc['id'] ?? '');
			$title = (string) ($doc['title'] ?? '(untitled)');
			if ($id === '') {
				continue;
			}
			[$badge, $isReimport] = $this->status($upserter, $id, DocumentUpserter::updatedAtOf($doc));

			printf(
				'<tr><th scope="row" class="check-column"><input type="checkbox" name="orimora_docs[]" value="%s" data-reimport="%s" /></th><td>%s</td><td>%s</td></tr>',
				esc_attr($id),
				$isReimport ? '1' : '0',
				esc_html($title),
				$badge
			);
		}

		echo '</tbody></table>';
		submit_button(__('Import selected as drafts', 'orimora-sync'), 'primary');
		echo '</form>';
	}

	/**
	 * @return array{0:string,1:bool} [badge html, isReimport]
	 */
	private function status(DocumentUpserter $upserter, string $orimoraId, string $updatedAt): array
	{
		$postId = $upserter->findExisting($orimoraId);
		if ($postId === null) {
			return ['<span class="dashicons dashicons-plus-alt2"></span> ' . esc_html__('new', 'orimora-sync'), false];
		}

		$stored = (string) get_post_meta($postId, META_UPDATED, true);
		if ($updatedAt !== '' && $stored !== '' && $stored !== $updatedAt) {
			return ['<strong>' . esc_html__('newer version available', 'orimora-sync') . '</strong>', true];
		}

		return [esc_html__('imported', 'orimora-sync'), true];
	}

	public function handleImport(): void
	{
		if (!current_user_can('edit_posts')) {
			wp_die(esc_html__('Insufficient permissions.', 'orimora-sync'), '', ['response' => 403]);
		}
		check_admin_referer(self::ACTION);

		$collectionId = isset($_POST['collection_id']) ? sanitize_text_field(wp_unslash($_POST['collection_id'])) : '';
		$selected = isset($_POST['orimora_docs']) && is_array($_POST['orimora_docs'])
			? array_map(static fn ($v): string => sanitize_text_field((string) $v), wp_unslash($_POST['orimora_docs']))
			: [];

		$counts = array_fill_keys(array_values(self::RESULT_ARGS), 0);

		if ($collectionId !== '' && $selected !== []) {
			try {
				// Import needs the bodies → request markdown here (the list view does not).
				$docs = OrimoraClient::fromSettings()->documents($collectionId, true);
				$byId = [];
				foreach ($docs as $doc) {
					$byId[(string) ($doc['id'] ?? '')] = $doc;
				}
				// This handler only ever runs for a logged-in user (admin-post.php),
				// so the import is bound to that user's capabilities.
				$upserter = new DocumentUpserter(ImportPolicy::forCurrentUser());
				foreach ($selected as $id) {
					if (!isset($byId[$id])) {
						$counts['failed']++;
						continue;
					}
					try {
						$counts = self::tally($counts, $upserter->import($byId[$id]));
					} catch (\Throwable $e) {
						$counts['failed']++;
					}
				}
			} catch (\RuntimeException $e) {
				$counts['failed'] = count($selected);
			}
		}

		$args = ['page' => self::SLUG];
		foreach (self::RESULT_ARGS as $arg => $counter) {
			// The three original counters are always sent (they make the notice
			// appear); the others only when something was skipped or reduced.
			if ($counts[$counter] > 0 || in_array($counter, ['created', 'updated', 'failed'], true)) {
				$args[$arg] = $counts[$counter];
			}
		}

		wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
		exit;
	}

	/**
	 * Adds one import result to the counters. Pure, so it is unit-testable.
	 *
	 * @param array<string,int> $counts
	 * @param array{postId:int|null, outcome:string, statusDowngraded:bool, termsSkipped:bool, mediaSkipped:bool} $result
	 * @return array<string,int>
	 */
	public static function tally(array $counts, array $result): array
	{
		if ($result['outcome'] === DocumentUpserter::OUTCOME_DENIED) {
			$counts['denied']++;
			return $counts;
		}

		$counts[$result['outcome'] === DocumentUpserter::OUTCOME_CREATED ? 'created' : 'updated']++;
		if ($result['statusDowngraded']) {
			$counts['downgraded']++;
		}
		if ($result['termsSkipped']) {
			$counts['noterms']++;
		}
		if ($result['mediaSkipped']) {
			$counts['nomedia']++;
		}

		return $counts;
	}

	/**
	 * The notice lines for a set of result counters: the summary first, then one
	 * line per kind of permission-related skip. Plain text — the caller escapes.
	 *
	 * @param array<string,int> $counts
	 * @return array<int,string>
	 */
	public static function resultLines(array $counts): array
	{
		$lines = [
			sprintf(
				/* translators: 1: created count, 2: updated count, 3: failed count */
				__('Import done: %1$d created, %2$d updated, %3$d failed.', 'orimora-sync'),
				$counts['created'] ?? 0,
				$counts['updated'] ?? 0,
				$counts['failed'] ?? 0
			),
		];

		$notes = [
			/* translators: %d: number of documents */
			'denied' => __('Skipped for lack of permission: %d. Either you may not edit the existing post, or you may not create posts of the mapped post type.', 'orimora-sync'),
			/* translators: %d: number of documents */
			'downgraded' => __('Saved as “Pending review” instead of the mapped status: %d. You may not publish posts of that post type.', 'orimora-sync'),
			/* translators: %d: number of documents */
			'noterms' => __('Created without the mapped term: %d. You may not assign terms of that taxonomy.', 'orimora-sync'),
			/* translators: %d: number of documents */
			'nomedia' => __('Imported with images left at their original address: %d. You may not upload files to the media library.', 'orimora-sync'),
		];
		foreach ($notes as $counter => $text) {
			if (($counts[$counter] ?? 0) > 0) {
				$lines[] = sprintf($text, $counts[$counter]);
			}
		}

		return $lines;
	}

	private function renderFlash(): void
	{
		if (!isset($_GET['orimora_created']) && !isset($_GET['orimora_updated']) && !isset($_GET['orimora_failed'])) {
			return;
		}

		$counts = [];
		foreach (self::RESULT_ARGS as $arg => $counter) {
			$counts[$counter] = isset($_GET[$arg]) ? absint(wp_unslash($_GET[$arg])) : 0;
		}

		$incomplete = $counts['failed'] + $counts['denied'] + $counts['downgraded'] + $counts['noterms'] + $counts['nomedia'];
		echo '<div class="notice ' . esc_attr($incomplete > 0 ? 'notice-warning' : 'notice-success') . ' is-dismissible">';
		foreach (self::resultLines($counts) as $line) {
			echo '<p>' . esc_html($line) . '</p>';
		}
		echo '</div>';
	}
}
