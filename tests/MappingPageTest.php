<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

use Orimora\Sync\Admin\MappingPage;
use PHPUnit\Framework\TestCase;

/**
 * The mapping editor posts an array of rows; sanitizeMappingRows is the parsing-
 * critical step that whitelists keys, trims, drops empty/invalid rows and reindexes.
 */
final class MappingPageTest extends TestCase
{
	public function testKeepsWhitelistedFieldsAndDropsUnknownKeys(): void
	{
		$out = MappingPage::sanitizeMappingRows([
			[
				'collection' => 'col-1',
				'post_type' => 'page',
				'status' => 'draft',
				'taxonomy' => 'category',
				'term' => 'news',
				'evil' => '<script>x</script>',
			],
		]);

		self::assertSame(
			[
				[
					'collection' => 'col-1',
					'post_type' => 'page',
					'status' => 'draft',
					'taxonomy' => 'category',
					'term' => 'news',
				],
			],
			$out
		);
	}

	public function testDropsRowsWithoutACollection(): void
	{
		$out = MappingPage::sanitizeMappingRows([
			['post_type' => 'page', 'status' => 'draft'], // no collection → dropped
			['collection' => 'col-2', 'post_type' => 'post'],
		]);

		self::assertCount(1, $out);
		self::assertSame('col-2', $out[0]['collection']);
	}

	public function testDropsEmptyStringValues(): void
	{
		$out = MappingPage::sanitizeMappingRows([
			['collection' => 'col-3', 'post_type' => '', 'status' => 'draft', 'taxonomy' => '', 'term' => ''],
		]);

		self::assertSame([['collection' => 'col-3', 'status' => 'draft']], $out);
	}

	public function testSkipsNonArrayRowsAndReindexes(): void
	{
		$out = MappingPage::sanitizeMappingRows([
			'new_5' => ['collection' => 'a'],
			'garbage',
			'new_9' => ['collection' => 'b'],
		]);

		// Non-array skipped; string keys reindexed to 0,1.
		self::assertSame([['collection' => 'a'], ['collection' => 'b']], $out);
	}

	public function testTrimsAndStripsTags(): void
	{
		$out = MappingPage::sanitizeMappingRows([
			['collection' => "  col-4  ", 'term' => "Hello <b>World</b>"],
		]);

		self::assertSame('col-4', $out[0]['collection']);
		self::assertSame('Hello World', $out[0]['term']);
	}

	public function testEmptyInputYieldsEmptyArray(): void
	{
		self::assertSame([], MappingPage::sanitizeMappingRows([]));
	}
}
