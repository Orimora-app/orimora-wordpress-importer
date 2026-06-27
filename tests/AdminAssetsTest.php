<?php

declare(strict_types=1);

namespace {
	// Plugin constants normally defined by the main plugin file. ORIMORA_SYNC_URL
	// is a GLOBAL define (not a namespaced const) — the regression this guards:
	// referencing it as a namespaced const fatals with "undefined constant".
	if (!defined('ORIMORA_SYNC_URL')) {
		define('ORIMORA_SYNC_URL', 'https://example.test/wp-content/plugins/orimora-sync/');
	}
	if (!defined('Orimora\\Sync\\VERSION')) {
		define('Orimora\\Sync\\VERSION', '0.0.0-test');
	}

	// Minimal WP-admin stubs for menu registration + asset enqueue.
	if (!function_exists('add_menu_page')) {
		function add_menu_page($pt, $mt, $cap, $slug, $cb = null, $icon = '', $pos = null)
		{
			return 'toplevel_page_' . $slug;
		}
	}
	if (!function_exists('add_submenu_page')) {
		function add_submenu_page($parent, $pt, $mt, $cap, $slug, $cb = null)
		{
			return $slug === $parent ? 'toplevel_page_' . $slug : 'orimora_page_' . $slug;
		}
	}
	if (!function_exists('wp_enqueue_style')) {
		function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false)
		{
			$GLOBALS['__orimora_enqueued'][] = (string) $src;
		}
	}
	if (!function_exists('wp_enqueue_script')) {
		function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $args = false)
		{
			$GLOBALS['__orimora_enqueued'][] = (string) $src;
		}
	}
	if (!function_exists('wp_localize_script')) {
		function wp_localize_script($handle, $name, $data)
		{
		}
	}
	if (!function_exists('__')) {
		function __($text, $domain = 'default')
		{
			return $text;
		}
	}
}

namespace Orimora\Sync\Tests {

	use Orimora\Sync\Admin\AdminArea;
	use PHPUnit\Framework\TestCase;

	/**
	 * Smoke test for the admin asset wiring. `php -l` cannot catch an undefined
	 * constant (e.g. referencing the global `ORIMORA_SYNC_URL` define as a
	 * namespaced const) — only running the code does. This exercises that path.
	 */
	final class AdminAssetsTest extends TestCase
	{
		protected function setUp(): void
		{
			$GLOBALS['__orimora_enqueued'] = [];
		}

		public function testEnqueueResolvesPluginConstantsWithoutFatal(): void
		{
			$area = new AdminArea();
			$area->registerMenu(); // captures the import/mapping hook suffixes

			// Each call references ORIMORA_SYNC_URL + VERSION — would fatal if either
			// constant is mis-referenced.
			$area->enqueueAssets('toplevel_page_orimora');
			$area->enqueueAssets('orimora_page_orimora-mapping');

			$srcs = implode(' ', $GLOBALS['__orimora_enqueued']);
			self::assertStringContainsString('assets/css/orimora-admin.css', $srcs);
			self::assertStringContainsString('assets/js/orimora-import-admin.js', $srcs);
			self::assertStringContainsString('assets/js/orimora-mapping-admin.js', $srcs);
			self::assertStringContainsString('https://example.test/', $srcs);
		}
	}
}
