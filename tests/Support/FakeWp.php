<?php

declare(strict_types=1);

namespace Orimora\Sync\Tests\Support;

/**
 * The state behind the WordPress stand-ins in wp-stubs.php: what the fake
 * WordPress knows (users' capabilities, options, post types, queued HTTP
 * answers) and what the code under test did to it. Reset per test.
 */
final class FakeWp
{
	/** The logged-in user; 0 = nobody (cron, WP-CLI). */
	public static int $userId = 0;
	/** The user the capabilities in $caps belong to. */
	public static int $capsOwner = 0;
	/** @var array<string,bool> capability (or "meta_cap:objectId") => granted */
	public static array $caps = [];
	/** @var array<string,mixed> */
	public static array $options = [];
	/** @var array<string,object> */
	public static array $postTypes = [];
	/** @var array<string,object> */
	public static array $taxonomies = [];
	/** @var array<string,int> Orimora document id => existing post id */
	public static array $existing = [];
	/** @var array<int,array<string,mixed>> */
	public static array $inserted = [];
	/** @var array<int,array<string,mixed>> */
	public static array $updated = [];
	/** @var array<int,array{0:int,1:string,2:mixed}> */
	public static array $meta = [];
	/** @var array<int,array{0:int,1:mixed,2:string}> */
	public static array $terms = [];
	/** @var array<string,mixed> filter hook => forced return value */
	public static array $filters = [];
	/** @var array<int,string> */
	public static array $appliedFilters = [];
	/** @var array<int,array<string,mixed>> */
	public static array $parsedBlocks = [];
	/** @var array<int,array{fn:string,url:string,args:array<string,mixed>}> */
	public static array $httpCalls = [];
	/** @var array<int,array<string,mixed>> responses handed out in call order */
	public static array $httpQueue = [];

	public static function reset(): void
	{
		self::$userId = 0;
		self::$capsOwner = 0;
		self::$caps = [];
		self::$options = [];
		self::$postTypes = [];
		self::$taxonomies = [];
		self::$existing = [];
		self::$inserted = [];
		self::$updated = [];
		self::$meta = [];
		self::$terms = [];
		self::$filters = [];
		self::$appliedFilters = [];
		self::$parsedBlocks = [];
		self::$httpCalls = [];
		self::$httpQueue = [];
	}

	/** Registers a post type with WordPress's default capability names. */
	public static function registerPostType(string $name, string $plural): void
	{
		self::$postTypes[$name] = (object) [
			'name' => $name,
			'cap'  => (object) [
				'edit_posts'    => 'edit_' . $plural,
				'create_posts'  => 'edit_' . $plural,
				'publish_posts' => 'publish_' . $plural,
			],
		];
	}

	public static function registerTaxonomy(string $name, string $assignCap): void
	{
		self::$taxonomies[$name] = (object) [
			'name' => $name,
			'cap'  => (object) ['assign_terms' => $assignCap],
		];
	}

	/** @param array<int,string> $caps */
	public static function actAs(int $userId, array $caps): void
	{
		self::$userId = $userId;
		self::$capsOwner = $userId;
		self::$caps = array_fill_keys($caps, true);
	}

	/**
	 * @param array<string,string> $headers
	 * @return array<string,mixed>
	 */
	public static function response(int $code, array $headers = [], string $body = ''): array
	{
		return ['response' => ['code' => $code], 'headers' => $headers, 'body' => $body];
	}

	/**
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function http(string $fn, string $url, array $args): array
	{
		self::$httpCalls[] = ['fn' => $fn, 'url' => $url, 'args' => $args];

		return array_shift(self::$httpQueue) ?? self::response(404);
	}
}
