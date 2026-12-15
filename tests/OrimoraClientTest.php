<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

require_once __DIR__ . '/Support/wp-stubs.php';

use Orimora\Sync\Api\OrimoraClient;
use Orimora\Sync\Tests\Support\FakeWp;
use PHPUnit\Framework\TestCase;

/**
 * WP-free unit tests for the Pull-API client: the parse helpers, and — against a
 * stubbed wp_remote_get — that the request carrying the token follows no redirect.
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

	public function test_token_request_does_not_follow_redirects(): void
	{
		FakeWp::reset();
		FakeWp::$httpQueue = [FakeWp::response(200, [], '{"data":[{"id":"c1"}]}')];

		$collections = (new OrimoraClient('https://wiki.example.test', 'kb_secret'))->collections();

		self::assertSame([['id' => 'c1']], $collections);
		self::assertCount(1, FakeWp::$httpCalls);
		self::assertSame('Bearer kb_secret', FakeWp::$httpCalls[0]['args']['headers']['Authorization']);
		self::assertSame(0, FakeWp::$httpCalls[0]['args']['redirection']);
	}

	public function test_redirect_answer_is_an_error_not_a_second_request(): void
	{
		FakeWp::reset();
		FakeWp::$httpQueue = [FakeWp::response(301, ['location' => 'https://elsewhere.example.net/api/v1/collections'])];

		try {
			(new OrimoraClient('https://wiki.example.test', 'kb_secret'))->collections();
			self::fail('a redirect must not be treated as success');
		} catch (\RuntimeException $e) {
			self::assertStringContainsString('redirect', $e->getMessage());
		}

		self::assertCount(1, FakeWp::$httpCalls);
	}
}
