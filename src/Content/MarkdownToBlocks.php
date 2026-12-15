<?php

declare(strict_types=1);

namespace Orimora\Sync\Content;

use DOMDocument;
use DOMElement;
use DOMNode;
use League\CommonMark\GithubFlavoredMarkdownConverter;

defined('ABSPATH') || exit;

/**
 * Converts the Markdown body delivered by Orimora into Gutenberg block markup.
 *
 * Strategy (lossless): Markdown → HTML (CommonMark/GFM) → map each top-level
 * HTML element onto a core block; anything unmapped falls back to a `core/html`
 * block so no content is ever dropped.
 *
 * Mermaid: Orimora serializes diagrams as ```mermaid fences (the source travels
 * as text). CommonMark renders that to `<pre><code class="language-mermaid">`.
 * We special-case it to a `core/html` block holding `<pre class="mermaid">…</pre>`
 * which the front-end Mermaid renderer (see Frontend\Mermaid) turns into a
 * diagram client-side.
 */
final class MarkdownToBlocks
{
	private const ROOT_ID = 'orimora-root';

	/**
	 * @param string $baseUrl Orimora base URL used to absolutize relative image
	 *                        paths (`/uploads/attachments/…`) that the Pull-API
	 *                        emits. Empty leaves sources untouched.
	 */
	public function __construct(private readonly string $baseUrl = '')
	{
	}

	public function convert(string $markdown): string
	{
		if (trim($markdown) === '') {
			return '';
		}

		// Security: escape raw HTML embedded in the Markdown instead of passing it
		// through. Without this, a document could carry `<script>`/`onerror=` that
		// the core/html fallback would render as live markup (stored XSS). The
		// body is whatever the authors on the Orimora instance wrote; pulling it
		// with the folder-share token says nothing about its content.
		$converter = new GithubFlavoredMarkdownConverter([
			'html_input'         => 'escape',
			'allow_unsafe_links' => false,
		]);
		$html = $converter->convert($markdown)->getContent();

		return $this->htmlToBlocks($html);
	}

	private function htmlToBlocks(string $html): string
	{
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML(
			'<?xml encoding="utf-8" ?><div id="' . self::ROOT_ID . '">' . $html . '</div>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();

		$root = $dom->getElementById(self::ROOT_ID);
		if (!$root instanceof DOMElement) {
			return $this->htmlBlock($html);
		}

		$blocks = [];
		foreach (iterator_to_array($root->childNodes) as $node) {
			if ($node->nodeType === XML_TEXT_NODE) {
				if (trim($node->textContent) === '') {
					continue;
				}
				$blocks[] = $this->block('core/paragraph', [], '<p>' . $this->saveHtml($dom, $node) . '</p>');
				continue;
			}
			if ($node instanceof DOMElement) {
				$blocks[] = $this->elementToBlock($dom, $node);
			}
		}

		return implode("\n\n", array_filter($blocks));
	}

	private function elementToBlock(DOMDocument $dom, DOMElement $el): string
	{
		$tag = strtolower($el->tagName);

		switch ($tag) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				return $this->block('core/heading', ['level' => (int) substr($tag, 1)], $this->saveHtml($dom, $el));

			case 'p':
				$image = $this->soleImage($el);
				return $image !== null
					? $this->imageBlock($image)
					: $this->block('core/paragraph', [], $this->saveHtml($dom, $el));

			case 'ul':
				return $this->block('core/list', [], $this->saveHtml($dom, $el));
			case 'ol':
				return $this->block('core/list', ['ordered' => true], $this->saveHtml($dom, $el));

			case 'pre':
				return $this->preToBlock($dom, $el);

			case 'blockquote':
				return $this->block('core/quote', [], $this->saveHtml($dom, $el));

			case 'table':
				return $this->block(
					'core/table',
					[],
					'<figure class="wp-block-table">' . $this->saveHtml($dom, $el) . '</figure>'
				);

			case 'hr':
				return $this->block('core/separator', [], '<hr class="wp-block-separator"/>');

			case 'img':
				return $this->imageBlock($el);

			default:
				// Unmapped element → core/html fallback. Defense-in-depth (M-3):
				// sanitize through wp_kses_post so the fallback can never emit
				// active markup (on top of CommonMark's html_input=escape).
				return $this->htmlBlock(wp_kses_post($this->saveHtml($dom, $el)));
		}
	}

	private function preToBlock(DOMDocument $dom, DOMElement $pre): string
	{
		$code = $pre->getElementsByTagName('code')->item(0);

		if ($code instanceof DOMElement && $this->hasClass($code, 'language-mermaid')) {
			// Mermaid: emit the raw source in a container the client renderer picks up.
			return $this->htmlBlock('<pre class="mermaid">' . esc_html($code->textContent) . '</pre>');
		}

		return $this->block('core/code', [], $this->saveHtml($dom, $pre));
	}

	private function imageBlock(DOMElement $img): string
	{
		// Orimora's Pull-API emits relative attachment paths (/uploads/attachments/…).
		// Absolutize them against the base URL so ImageImporter can fetch + sideload
		// them into the media library (and any hotlink fallback still resolves).
		$src = $this->absolutize($img->getAttribute('src'));
		$alt = $img->getAttribute('alt');
		$html = '<figure class="wp-block-image"><img src="' . esc_url($src) . '" alt="' . esc_attr($alt) . '"/></figure>';

		return $this->block('core/image', [], $html);
	}

	/** Prefixes a root-relative path with the base URL; leaves absolute/other URLs as-is. */
	private function absolutize(string $src): string
	{
		if ($this->baseUrl !== '' && str_starts_with($src, '/') && !str_starts_with($src, '//')) {
			return $this->baseUrl . $src;
		}

		return $src;
	}

	/**
	 * Returns the lone <img> if the paragraph wraps only an image (Markdown
	 * renders standalone images inside a <p>), else null.
	 */
	private function soleImage(DOMElement $p): ?DOMElement
	{
		$image = null;
		foreach ($p->childNodes as $child) {
			if ($child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '') {
				continue;
			}
			if ($child instanceof DOMElement && strtolower($child->tagName) === 'img' && $image === null) {
				$image = $child;
				continue;
			}
			return null; // other content present → not a sole image
		}

		return $image;
	}

	private function hasClass(DOMElement $el, string $class): bool
	{
		$classes = preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];

		return in_array($class, $classes, true);
	}

	/**
	 * @param array<string,mixed> $attrs
	 *
	 * Core blocks serialize WITHOUT the `core/` namespace in the comment
	 * delimiter — `<!-- wp:heading -->`, not `<!-- wp:core/heading -->` — matching
	 * what WordPress itself emits. Third-party blocks keep their full name.
	 */
	private function block(string $name, array $attrs, string $innerHtml): string
	{
		$serialized = str_starts_with($name, 'core/') ? substr($name, 5) : $name;
		$encoded    = $attrs === [] ? '' : ' ' . wp_json_encode($attrs);

		return "<!-- wp:{$serialized}{$encoded} -->\n{$innerHtml}\n<!-- /wp:{$serialized} -->";
	}

	private function htmlBlock(string $html): string
	{
		return "<!-- wp:html -->\n{$html}\n<!-- /wp:html -->";
	}

	private function saveHtml(DOMDocument $dom, DOMNode $node): string
	{
		return (string) $dom->saveHTML($node);
	}
}
