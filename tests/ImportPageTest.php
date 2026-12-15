<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

require_once __DIR__ . '/Support/wp-stubs.php';

use Orimora\Sync\Admin\ImportPage;
use Orimora\Sync\Sync\DocumentUpserter;
use PHPUnit\Framework\TestCase;

/**
 * What the importer skipped or reduced for lack of permission has to reach the
 * user: these pin the counting and the wording of the result notice.
 */
final class ImportPageTest extends TestCase
{
	private const ZERO = [
		'created' => 0,
		'updated' => 0,
		'failed' => 0,
		'denied' => 0,
		'downgraded' => 0,
		'noterms' => 0,
		'nomedia' => 0,
	];

	/**
	 * @param array<string,mixed> $overrides
	 * @return array{postId:int|null, outcome:string, statusDowngraded:bool, termsSkipped:bool, mediaSkipped:bool}
	 */
	private static function importResult(string $outcome, array $overrides = []): array
	{
		return array_merge([
			'postId' => $outcome === DocumentUpserter::OUTCOME_DENIED ? null : 1,
			'outcome' => $outcome,
			'statusDowngraded' => false,
			'termsSkipped' => false,
			'mediaSkipped' => false,
		], $overrides);
	}

	public function testDeniedDocumentCountsAsNeitherCreatedNorUpdated(): void
	{
		$counts = ImportPage::tally(self::ZERO, self::importResult(DocumentUpserter::OUTCOME_DENIED));

		self::assertSame(array_merge(self::ZERO, ['denied' => 1]), $counts);
	}

	public function testCreatedWithReductionsCountsEachReduction(): void
	{
		$counts = ImportPage::tally(self::ZERO, self::importResult(DocumentUpserter::OUTCOME_CREATED, [
			'statusDowngraded' => true,
			'termsSkipped' => true,
			'mediaSkipped' => true,
		]));
		$counts = ImportPage::tally($counts, self::importResult(DocumentUpserter::OUTCOME_UPDATED));

		self::assertSame(
			['created' => 1, 'updated' => 1, 'failed' => 0, 'denied' => 0, 'downgraded' => 1, 'noterms' => 1, 'nomedia' => 1],
			$counts
		);
	}

	public function testCleanImportShowsOnlyTheSummary(): void
	{
		$lines = ImportPage::resultLines(array_merge(self::ZERO, ['created' => 2, 'updated' => 1]));

		self::assertSame(['Import done: 2 created, 1 updated, 0 failed.'], $lines);
	}

	public function testEverySkipAndReductionGetsItsOwnLine(): void
	{
		$lines = ImportPage::resultLines([
			'created' => 3,
			'updated' => 0,
			'failed' => 0,
			'denied' => 4,
			'downgraded' => 2,
			'noterms' => 1,
			'nomedia' => 5,
		]);

		self::assertCount(5, $lines);
		self::assertStringContainsString('Skipped for lack of permission: 4.', $lines[1]);
		self::assertStringContainsString('instead of the mapped status: 2.', $lines[2]);
		self::assertStringContainsString('without the mapped term: 1.', $lines[3]);
		self::assertStringContainsString('left at their original address: 5.', $lines[4]);
	}
}
