<?php

declare(strict_types=1);

namespace Orimora\Sync\Frontend;

use const Orimora\Sync\VERSION;

defined('ABSPATH') || exit;

/**
 * Renders Orimora-published Mermaid diagrams client-side using the **bundled**
 * Mermaid library (no CDN). MarkdownToBlocks emits `<pre class="mermaid">…</pre>`;
 * the library + init script are enqueued only on singular views that actually
 * contain such a block, and Mermaid runs in strict security mode.
 */
final class Mermaid
{
	private const LIB_HANDLE  = 'orimora-sync-mermaid-lib';
	private const INIT_HANDLE = 'orimora-sync-mermaid';
	private const LIB_FILE    = 'assets/vendor/mermaid-11.15.0.min.js';
	private const INIT_FILE   = 'assets/js/orimora-mermaid.js';

	public function register(): void
	{
		add_action('wp_enqueue_scripts', [$this, 'maybeEnqueue']);
	}

	public function maybeEnqueue(): void
	{
		if (!is_singular()) {
			return;
		}

		$post = get_post();
		if ($post === null || !str_contains((string) $post->post_content, 'class="mermaid"')) {
			return;
		}

		$base = defined('ORIMORA_SYNC_URL') ? \ORIMORA_SYNC_URL : plugin_dir_url(__DIR__ . '/../');

		// Library version pinned via the filename; init versioned with the plugin.
		wp_enqueue_script(self::LIB_HANDLE, $base . self::LIB_FILE, [], '11.15.0', true);
		wp_enqueue_script(self::INIT_HANDLE, $base . self::INIT_FILE, [self::LIB_HANDLE], VERSION, true);
	}
}
