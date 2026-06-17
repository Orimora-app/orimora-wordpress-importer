<?php

declare(strict_types=1);

namespace Orimora\Sync;

use Orimora\Sync\Admin\BrowseImportPage;
use Orimora\Sync\Frontend\Mermaid;
use Orimora\Sync\Settings\SettingsPage;

defined('ABSPATH') || exit;

/**
 * Plugin bootstrap. Pull model (design §7): there is NO inbound endpoint — the
 * plugin only browses + imports from a folder share. Moving parts:
 *   - the admin "Browse & Import" page (Tools → Orimora Import),
 *   - the admin settings page (connection + per-collection mapping),
 *   - the front-end Mermaid renderer.
 */
final class Plugin
{
	private static ?Plugin $instance = null;

	public static function instance(): self
	{
		return self::$instance ??= new self();
	}

	private function __construct()
	{
	}

	public function boot(): void
	{
		add_action('init', static function (): void {
			load_plugin_textdomain('orimora-sync', false, dirname(plugin_basename(\ORIMORA_SYNC_FILE)) . '/languages');
		});

		(new Mermaid())->register();

		if (is_admin()) {
			(new SettingsPage())->register();
			(new BrowseImportPage())->register();
		}
	}
}
