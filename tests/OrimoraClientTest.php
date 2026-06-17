<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

use Orimora\Sync\Api\OrimoraClient;
use PHPUnit\Framework\TestCase;

/**
 * WP-free unit tests for the parse helpers of the Pull-API client (the HTTP call
 * itself needs a WP runtime and is out of scope here).
 */
final class OrimoraClientTest extends TestCase
{
	public function test_decodeBody_parses_object(): void
	{
		$decoded = OrimoraClient::decodeBody('{"data":[{"id":"a"}],"total":1}');
		self::assertSame(1, $decoded['total']);
		self::assertCount(1, $decoded['data']);
	}

	public function test_decodeBody_throws_on_invalid_json(): void
	{
		$this->expectException(\RuntimeException::class);
		OrimoraClient::decodeBody('not json');
	}

	public function test_decodeBody_throws_on_non_object(): void
	{
		// A bare JSON array/scalar is not a valid Pull-API envelope.
		$this->expectException(\RuntimeException::class);
		OrimoraClient::decodeBody('42');
	}

	public function test_extractData_returns_object_rows_only(): void
	{
		$rows = OrimoraClient::extractData([
			'data'  => [['id' => 'a'], ['id' => 'b'], 'garbage', 7],
			'total' => 2,
		]);
		self::assertCount(2, $rows);
		self::assertSame('a', $rows[0]['id']);
		self::assertSame('b', $rows[1]['id']);
	}

	public function test_extractData_empty_when_no_data(): void
	{
		self::assertSame([], OrimoraClient::extractData(['total' => 0]));
		self::assertSame([], OrimoraClient::extractData(['data' => 'nope']));
	}
}
