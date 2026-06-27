<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

use Orimora\Sync\Sync\DocumentUpserter;
use PHPUnit\Framework\TestCase;

/**
 * The v1 API keys document fields in camelCase (`collectionId`, `updatedAt`).
 * Reading snake_case silently broke per-collection mapping + "newer version"
 * detection — these pin the correct field reads.
 */
final class DocumentUpserterTest extends TestCase
{
	public function testCollectionIdReadsCamelCase(): void
	{
		self::assertSame('col-abc', DocumentUpserter::collectionIdOf(['collectionId' => 'col-abc']));
	}

	public function testCollectionIdFallsBackToSnakeCase(): void
	{
		self::assertSame('col-xyz', DocumentUpserter::collectionIdOf(['collection_id' => 'col-xyz']));
	}

	public function testCollectionIdIsNullWhenMissingOrEmpty(): void
	{
		self::assertNull(DocumentUpserter::collectionIdOf([]));
		self::assertNull(DocumentUpserter::collectionIdOf(['collectionId' => '']));
	}

	public function testUpdatedAtReadsCamelCase(): void
	{
		self::assertSame(
			'2026-06-27T10:00:00Z',
			DocumentUpserter::updatedAtOf(['updatedAt' => '2026-06-27T10:00:00Z'])
		);
	}

	public function testUpdatedAtFallsBackToSnakeCaseAndDefaultsEmpty(): void
	{
		self::assertSame('t', DocumentUpserter::updatedAtOf(['updated_at' => 't']));
		self::assertSame('', DocumentUpserter::updatedAtOf([]));
	}
}
