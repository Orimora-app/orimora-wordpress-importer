<?php

declare(strict_types=1);

namespace Orimora\Sync\Admin;

use Orimora\Sync\Api\OrimoraClient;
use Orimora\Sync\Settings\Settings;
use Orimora\Sync\Sync\DocumentUpserter;

use const Orimora\Sync\META_UPDATED;

defined('ABSPATH') || exit;

/**
 * Orimora → Import: browse the shared folder's published documents and import the
 * selected ones as drafts (pull). Re-import is explicit and always warned (it
 * replaces title + body — the editor owns everything else, §4/§5).
 *
 * Capability: `edit_posts` (importing creates posts). The connection/token lives
 * on the admin-only Connection page.
 */
final class ImportPage
{
	/** Top-level menu slug; also the Import sub-page slug. */
	public const SLUG = 'orimora';
	public const ACTION = 'orimora_sync_import';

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

		$upserter = new DocumentUpserter();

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

		$created = 0;
		$updated = 0;
		$failed = 0;

		if ($collectionId !== '' && $selected !== []) {
			try {
				// Import needs the bodies → request markdown here (the list view does not).
				$docs = OrimoraClient::fromSettings()->documents($collectionId, true);
				$byId = [];
				foreach ($docs as $doc) {
					$byId[(string) ($doc['id'] ?? '')] = $doc;
				}
				$upserter = new DocumentUpserter();
				foreach ($selected as $id) {
					if (!isset($byId[$id])) {
						$failed++;
						continue;
					}
					try {
						$res = $upserter->import($byId[$id]);
						$res['created'] ? $created++ : $updated++;
					} catch (\Throwable $e) {
						$failed++;
					}
				}
			} catch (\RuntimeException $e) {
				$failed = count($selected);
			}
		}

		wp_safe_redirect(add_query_arg(
			[
				'page' => self::SLUG,
				'orimora_created' => $created,
				'orimora_updated' => $updated,
				'orimora_failed' => $failed,
			],
			admin_url('admin.php')
		));
		exit;
	}

	private function renderFlash(): void
	{
		if (!isset($_GET['orimora_created']) && !isset($_GET['orimora_updated']) && !isset($_GET['orimora_failed'])) {
			return;
		}
		$created = isset($_GET['orimora_created']) ? (int) $_GET['orimora_created'] : 0;
		$updated = isset($_GET['orimora_updated']) ? (int) $_GET['orimora_updated'] : 0;
		$failed = isset($_GET['orimora_failed']) ? (int) $_GET['orimora_failed'] : 0;

		$class = $failed > 0 ? 'notice-warning' : 'notice-success';
		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			esc_attr($class),
			esc_html(sprintf(
				/* translators: 1: created count, 2: updated count, 3: failed count */
				__('Import done: %1$d created, %2$d updated, %3$d failed.', 'orimora-sync'),
				$created,
				$updated,
				$failed
			))
		);
	}
}
