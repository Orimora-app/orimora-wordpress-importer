<?php

declare(strict_types=1);

namespace Orimora\Sync\Admin;

use const Orimora\Sync\VERSION;
use const Orimora\Sync\ORIMORA_SYNC_URL;

defined('ABSPATH') || exit;

/**
 * One consolidated "Orimora" admin area (top-level menu) instead of the old split
 * across Settings → Orimora Sync and Tools → Orimora Import.
 *
 * Capability split is preserved per sub-page: Import is `edit_posts` (editors can
 * import), Mapping + Connection are `manage_options` (admin-only — the connection
 * holds the token). Editors therefore see only "Orimora → Import".
 */
final class AdminArea
{
	private ImportPage $import;
	private MappingPage $mapping;
	private ConnectionPage $connection;

	/** Hook suffixes returned by add_*_page, used to scope asset loading. */
	private string $importHook = '';
	private string $mappingHook = '';

	public function __construct()
	{
		$this->import = new ImportPage();
		$this->mapping = new MappingPage();
		$this->connection = new ConnectionPage();
	}

	public function register(): void
	{
		add_action('admin_menu', [$this, 'registerMenu']);
		add_action('admin_init', [$this->mapping, 'registerSettings']);
		add_action('admin_post_' . ImportPage::ACTION, [$this->import, 'handleImport']);
		add_action('admin_post_' . ConnectionPage::ACTION, [$this->connection, 'handleSave']);
		add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
	}

	public function registerMenu(): void
	{
		$this->importHook = (string) add_menu_page(
			__('Orimora', 'orimora-sync'),
			__('Orimora', 'orimora-sync'),
			'edit_posts',
			ImportPage::SLUG,
			[$this->import, 'render'],
			'dashicons-images-alt2',
			58
		);

		// First submenu shares the parent slug → renames the auto-created entry
		// from "Orimora" to "Import".
		add_submenu_page(
			ImportPage::SLUG,
			__('Import', 'orimora-sync'),
			__('Import', 'orimora-sync'),
			'edit_posts',
			ImportPage::SLUG,
			[$this->import, 'render']
		);

		$this->mappingHook = (string) add_submenu_page(
			ImportPage::SLUG,
			__('Mapping', 'orimora-sync'),
			__('Mapping', 'orimora-sync'),
			'manage_options',
			MappingPage::SLUG,
			[$this->mapping, 'render']
		);

		add_submenu_page(
			ImportPage::SLUG,
			__('Connection', 'orimora-sync'),
			__('Connection', 'orimora-sync'),
			'manage_options',
			ConnectionPage::SLUG,
			[$this->connection, 'render']
		);
	}

	public function enqueueAssets(string $hook): void
	{
		// Shared, tiny admin polish on every Orimora page.
		if (str_contains($hook, 'orimora')) {
			wp_enqueue_style(
				'orimora-sync-admin',
				ORIMORA_SYNC_URL . 'assets/css/orimora-admin.css',
				[],
				VERSION
			);
		}

		if ($hook === $this->importHook) {
			wp_enqueue_script(
				'orimora-sync-import',
				ORIMORA_SYNC_URL . 'assets/js/orimora-import-admin.js',
				[],
				VERSION,
				true
			);
			wp_localize_script('orimora-sync-import', 'orimoraImport', [
				'confirmReimport' => __(
					'Re-import selected documents? This replaces their title and body in WordPress (your slug, status and SEO are kept).',
					'orimora-sync'
				),
			]);
		}

		if ($hook === $this->mappingHook) {
			wp_enqueue_script(
				'orimora-sync-mapping',
				ORIMORA_SYNC_URL . 'assets/js/orimora-mapping-admin.js',
				[],
				VERSION,
				true
			);
		}
	}
}
