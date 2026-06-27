<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

use Orimora\Sync\Content\MarkdownToBlocks;
use PHPUnit\Framework\TestCase;

/**
 * Validates the Markdown → Gutenberg block conversion (commonmark integration +
 * the block mapping, incl. the Mermaid special-case and the lossless fallback).
 */
final class MarkdownToBlocksTest extends TestCase
{
	private MarkdownToBlocks $converter;

	protected function setUp(): void
	{
		$this->converter = new MarkdownToBlocks();
	}

	public function testEmptyInputYieldsEmptyString(): void
	{
		self::assertSame('', $this->converter->convert("   \n  "));
	}

	public function testHeadingBecomesCoreHeadingWithLevel(): void
	{
		$out = $this->converter->convert('## Hello world');

		self::assertStringContainsString('<!-- wp:heading {"level":2} -->', $out);
		self::assertStringContainsString('Hello world', $out);
		self::assertStringContainsString('<!-- /wp:heading -->', $out);
	}

	public function testParagraphBecomesCoreParagraph(): void
	{
		$out = $this->converter->convert('Just a sentence.');

		self::assertStringContainsString('<!-- wp:paragraph -->', $out);
		self::assertStringContainsString('Just a sentence.', $out);
	}

	public function testMermaidFenceBecomesMermaidContainerNotCode(): void
	{
		$md  = "```mermaid\ngraph TD\n  A --> B\n```";
		$out = $this->converter->convert($md);

		// core/html block holding the mermaid container the front-end renders.
		self::assertStringContainsString('<!-- wp:html -->', $out);
		self::assertStringContainsString('<pre class="mermaid">', $out);
		self::assertStringContainsString('graph TD', $out);
		// Must NOT be a plain code block.
		self::assertStringNotContainsString('wp:code', $out);
	}

	public function testNonMermaidFenceBecomesCoreCode(): void
	{
		$md  = "```js\nconst x = 1;\n```";
		$out = $this->converter->convert($md);

		self::assertStringContainsString('<!-- wp:code -->', $out);
		self::assertStringNotContainsString('class="mermaid"', $out);
	}

	public function testListBecomesCoreList(): void
	{
		$out = $this->converter->convert("- one\n- two");

		self::assertStringContainsString('<!-- wp:list -->', $out);
		self::assertStringContainsString('one', $out);
	}

	public function testRawHtmlIsEscapedNotPassedThrough(): void
	{
		$out = $this->converter->convert("Hello <script>alert(1)</script> world");

		// The <script> must be escaped (stored as text), never emitted as live markup.
		self::assertStringNotContainsString('<script>', $out);
		self::assertStringContainsString('&lt;script&gt;', $out);
	}

	public function testCoreBlocksSerializeWithoutCoreNamespace(): void
	{
		// Canonical WordPress form: `<!-- wp:heading -->`, not `wp:core/heading`.
		$out = $this->converter->convert('# Title');
		self::assertStringContainsString('<!-- wp:heading', $out);
		self::assertStringNotContainsString('wp:core/', $out);
	}

	public function testRelativeImageSrcIsAbsolutizedAgainstBaseUrl(): void
	{
		// Orimora's Pull-API emits relative attachment paths; with a base URL they
		// must become absolute so the image importer can fetch + sideload them.
		$out = (new MarkdownToBlocks('https://wiki.example.com'))
			->convert('![cat](/uploads/attachments/team/cat.png)');

		self::assertStringContainsString('<!-- wp:image -->', $out);
		self::assertStringContainsString(
			'src="https://wiki.example.com/uploads/attachments/team/cat.png"',
			$out
		);
	}

	public function testImageSrcLeftUntouchedWithoutBaseUrlOrWhenAbsolute(): void
	{
		// No base URL → relative stays relative (existing behaviour).
		$rel = (new MarkdownToBlocks())->convert('![x](/uploads/a.png)');
		self::assertStringContainsString('src="/uploads/a.png"', $rel);

		// Already-absolute is never double-prefixed, even with a base URL set.
		$abs = (new MarkdownToBlocks('https://wiki.example.com'))
			->convert('![x](https://cdn.example.com/a.png)');
		self::assertStringContainsString('src="https://cdn.example.com/a.png"', $abs);
	}
}
