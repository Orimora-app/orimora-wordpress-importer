<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests;

require_once __DIR__ . '/Support/wp-stubs.php';

use Orimora\Sync\Sync\ImageImporter;
use Orimora\Sync\Tests\Support\FakeWp;
use PHPUnit\Framework\TestCase;

/**
 * Outbound rules of the image sideloader: the folder-share token goes to the
 * Orimora origin only — never along a redirect, never to a look-alike address —
 * and a download cut off at the size limit is not stored as if it were complete.
 */
final class ImageImporterTest extends TestCase
{
	private const BASE = 'https://wiki.example.test';
	private const TOKEN = 'kb_secret';
	private const MAX_BYTES = 15728640;

	protected function setUp(): void
	{
		FakeWp::reset();
	}

	/** Runs the importer over a post whose only block is an image with this source. */
	private function importImage(string $src, string $token = self::TOKEN): void
	{
		FakeWp::$parsedBlocks = [[
			'blockName'    => 'core/image',
			'attrs'        => [],
			'innerBlocks'  => [],
			'innerHTML'    => '<figure class="wp-block-image"><img src="' . $src . '" alt=""/></figure>',
			'innerContent' => [],
		]];

		(new ImageImporter(self::BASE, $token))->importForPost(1, 'ignored by the stub');
	}

	/** @param array<string,mixed> $call */
	private static function authorizationOf(array $call): ?string
	{
		return $call['args']['headers']['Authorization'] ?? null;
	}

	public function testTokenRequestDoesNotFollowRedirects(): void
	{
		FakeWp::$httpQueue = [FakeWp::response(404)];

		$this->importImage(self::BASE . '/uploads/a.png');

		self::assertCount(1, FakeWp::$httpCalls);
		self::assertSame('wp_remote_get', FakeWp::$httpCalls[0]['fn']);
		self::assertSame('Bearer ' . self::TOKEN, self::authorizationOf(FakeWp::$httpCalls[0]));
		self::assertSame(0, FakeWp::$httpCalls[0]['args']['redirection']);
	}

	public function testRedirectToAnotherHostIsFollowedWithoutTheToken(): void
	{
		FakeWp::$httpQueue = [
			FakeWp::response(302, ['location' => 'https://storage.example.net/signed/a.png']),
			FakeWp::response(200, ['content-type' => 'text/html'], 'not an image'),
		];

		$this->importImage(self::BASE . '/uploads/a.png');

		self::assertCount(2, FakeWp::$httpCalls);
		self::assertSame('wp_safe_remote_get', FakeWp::$httpCalls[1]['fn']);
		self::assertSame('https://storage.example.net/signed/a.png', FakeWp::$httpCalls[1]['url']);
		self::assertNull(self::authorizationOf(FakeWp::$httpCalls[1]));
	}

	public function testRedirectWithinTheOrimoraOriginKeepsTheToken(): void
	{
		FakeWp::$httpQueue = [
			FakeWp::response(301, ['location' => '/files/a.png']),
			FakeWp::response(404),
		];

		$this->importImage(self::BASE . '/uploads/a.png');

		self::assertCount(2, FakeWp::$httpCalls);
		self::assertSame('wp_remote_get', FakeWp::$httpCalls[1]['fn']);
		self::assertSame(self::BASE . '/files/a.png', FakeWp::$httpCalls[1]['url']);
		self::assertSame('Bearer ' . self::TOKEN, self::authorizationOf(FakeWp::$httpCalls[1]));
		self::assertSame(0, FakeWp::$httpCalls[1]['args']['redirection']);
	}

	public function testRedirectLoopOnTheOrimoraOriginStops(): void
	{
		FakeWp::$httpQueue = array_fill(0, 10, FakeWp::response(302, ['location' => '/loop']));

		$this->importImage(self::BASE . '/uploads/a.png');

		self::assertCount(4, FakeWp::$httpCalls); // the request + 3 redirects
	}

	public function testRedirectToANonHttpAddressIsNotFollowed(): void
	{
		FakeWp::$httpQueue = [FakeWp::response(302, ['location' => 'file:///etc/passwd'])];

		$this->importImage(self::BASE . '/uploads/a.png');

		self::assertCount(1, FakeWp::$httpCalls);
	}

	public function testForeignHostNeverSeesTheToken(): void
	{
		$this->importImage('https://images.example.org/a.png');

		self::assertCount(1, FakeWp::$httpCalls);
		self::assertSame('wp_safe_remote_get', FakeWp::$httpCalls[0]['fn']);
		self::assertNull(self::authorizationOf(FakeWp::$httpCalls[0]));
	}

	public function testOtherSchemeOrPortOfTheOrimoraHostNeverSeesTheToken(): void
	{
		foreach (['http://wiki.example.test/a.png', 'https://wiki.example.test:8443/a.png'] as $src) {
			FakeWp::$httpCalls = [];

			$this->importImage($src);

			self::assertCount(1, FakeWp::$httpCalls, $src);
			self::assertSame('wp_safe_remote_get', FakeWp::$httpCalls[0]['fn'], $src);
			self::assertNull(self::authorizationOf(FakeWp::$httpCalls[0]), $src);
		}
	}

	public function testOriginComparisonNormalizesCaseAndDefaultPorts(): void
	{
		self::assertSame('https://wiki.example.test:443', ImageImporter::originOf('HTTPS://Wiki.Example.Test/x'));
		self::assertSame(
			ImageImporter::originOf('https://wiki.example.test'),
			ImageImporter::originOf('https://wiki.example.test:443/a.png')
		);
		self::assertSame('http://wiki.example.test:80', ImageImporter::originOf('http://wiki.example.test'));
		self::assertNull(ImageImporter::originOf('ftp://wiki.example.test/a.png'));
		self::assertNull(ImageImporter::originOf('/relative/a.png'));
		self::assertNull(ImageImporter::originOf(''));
	}

	public function testAmbiguousUrlsAreNeverTheOrimoraOrigin(): void
	{
		$ambiguous = [
			'https://wiki.example.test@evil.example.net/a.png',
			'https://evil.example.net\\@wiki.example.test/a.png',
			'https://user:pass@wiki.example.test/a.png',
			"https://wiki.example.test/a.png\r\nHost: evil.example.net",
			'https://wiki.example.test /a.png',
		];
		foreach ($ambiguous as $src) {
			self::assertNull(ImageImporter::originOf($src), $src);
		}
		self::assertNotSame(
			ImageImporter::originOf(self::BASE),
			ImageImporter::originOf('https://wiki.example.test.evil.example.net/a.png')
		);
	}

	public function testBodyAtTheSizeLimitCountsAsTruncated(): void
	{
		self::assertTrue(ImageImporter::isAcceptableSize(1));
		self::assertTrue(ImageImporter::isAcceptableSize(self::MAX_BYTES - 1));
		self::assertFalse(ImageImporter::isAcceptableSize(self::MAX_BYTES));
		self::assertFalse(ImageImporter::isAcceptableSize(self::MAX_BYTES + 1));
		self::assertFalse(ImageImporter::isAcceptableSize(0));
	}
}
