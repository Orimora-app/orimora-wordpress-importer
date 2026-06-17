/**
 * Renders Orimora-published Mermaid diagrams client-side.
 *
 * MarkdownToBlocks emits <pre class="mermaid">…source…</pre>; the vendored
 * Mermaid library (loaded as the dependency `orimora-sync-mermaid-lib`) exposes
 * the global `mermaid`. We run it in strict security mode so diagram source can
 * never inject markup/scripts, and follow the OS colour scheme.
 *
 * No network access — the library is bundled with the plugin (no CDN).
 */
(function () {
	'use strict';

	if (typeof window === 'undefined' || !window.mermaid) {
		return;
	}

	var prefersDark =
		typeof window.matchMedia === 'function' &&
		window.matchMedia('(prefers-color-scheme: dark)').matches;

	window.mermaid.initialize({
		startOnLoad: false,
		securityLevel: 'strict',
		theme: prefersDark ? 'dark' : 'default',
	});

	function render() {
		var nodes = document.querySelectorAll('pre.mermaid');
		if (!nodes.length) {
			return;
		}
		try {
			window.mermaid.run({ nodes: nodes });
		} catch (e) {
			// Mermaid surfaces its own parse errors in the diagram element.
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', render);
	} else {
		render();
	}
})();
