<?php

declare(strict_types=1);

/**
 * In-memory stand-ins for the WordPress functions the import path calls, so the
 * capability rules and the outbound-request rules can be tested without a WP
 * runtime. Every stub is guarded with function_exists/class_exists, so a real WP
 * test harness never redeclares them. State lives in FakeWp and is reset per test.
 *
 * Global functions and classes, so this file is loaded with require_once (and
 * kept out of Composer's class map, see composer.json).
 */

use Orimora\Sync\Tests\Support\FakeWp;

foreach (
	[
		'Orimora\\Sync\\OPTION_KEY'     => 'orimora_sync_settings',
		'Orimora\\Sync\\URL_OPTION'     => 'orimora_sync_url',
		'Orimora\\Sync\\TOKEN_OPTION'   => 'orimora_sync_token',
		'Orimora\\Sync\\META_ID'        => '_orimora_id',
		'Orimora\\Sync\\META_UPDATED'   => '_orimora_updated_at',
		'Orimora\\Sync\\META_IMAGE_SRC' => '_orimora_src',
	] as $orimoraConstant => $orimoraValue
) {
	if (!defined($orimoraConstant)) {
		define($orimoraConstant, $orimoraValue);
	}
}

if (!class_exists('WP_Error')) {
	class WP_Error
	{
	}
}
if (!class_exists('WP_Query')) {
	class WP_Query
	{
		/** @var array<int,int> */
		public array $posts = [];

		/** @param array<string,mixed> $args */
		public function __construct(array $args = [])
		{
			$id = FakeWp::$existing[(string) ($args['meta_value'] ?? '')] ?? null;
			$this->posts = $id !== null ? [$id] : [];
		}
	}
}
if (!class_exists('WP_Http')) {
	class WP_Http
	{
		public static function make_absolute_url($maybe_relative_path, $url)
		{
			if (preg_match('#^[a-z][a-z0-9+.-]*://#i', (string) $maybe_relative_path)) {
				return (string) $maybe_relative_path;
			}
			$parts = parse_url((string) $url);
			$origin = ($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? '')
				. (isset($parts['port']) ? ':' . $parts['port'] : '');

			return $origin . '/' . ltrim((string) $maybe_relative_path, '/');
		}
	}
}

if (!function_exists('__')) {
	function __($text, $domain = 'default')
	{
		return $text;
	}
}
if (!function_exists('get_option')) {
	function get_option($name, $default = false)
	{
		return FakeWp::$options[$name] ?? $default;
	}
}
if (!function_exists('untrailingslashit')) {
	function untrailingslashit($value)
	{
		return rtrim((string) $value, '/\\');
	}
}
if (!function_exists('get_current_user_id')) {
	function get_current_user_id()
	{
		return FakeWp::$userId;
	}
}
if (!function_exists('user_can')) {
	function user_can($user, $capability, ...$args)
	{
		if ((int) $user !== FakeWp::$capsOwner) {
			return false;
		}
		$key = $args === [] ? (string) $capability : $capability . ':' . $args[0];

		return FakeWp::$caps[$key] ?? false;
	}
}
if (!function_exists('get_post_type_object')) {
	function get_post_type_object($name)
	{
		return FakeWp::$postTypes[(string) $name] ?? null;
	}
}
if (!function_exists('taxonomy_exists')) {
	function taxonomy_exists($name)
	{
		return isset(FakeWp::$taxonomies[(string) $name]);
	}
}
if (!function_exists('get_taxonomy')) {
	function get_taxonomy($name)
	{
		return FakeWp::$taxonomies[(string) $name] ?? false;
	}
}
if (!function_exists('wp_insert_post')) {
	function wp_insert_post($postarr, $wp_error = false)
	{
		FakeWp::$inserted[] = $postarr;

		return 1000 + count(FakeWp::$inserted);
	}
}
if (!function_exists('wp_update_post')) {
	function wp_update_post($postarr = [], $wp_error = false)
	{
		FakeWp::$updated[] = $postarr;

		return (int) $postarr['ID'];
	}
}
if (!function_exists('is_wp_error')) {
	function is_wp_error($thing)
	{
		return $thing instanceof \WP_Error;
	}
}
if (!function_exists('update_post_meta')) {
	function update_post_meta($post_id, $key, $value)
	{
		FakeWp::$meta[] = [(int) $post_id, (string) $key, $value];

		return true;
	}
}
if (!function_exists('wp_set_object_terms')) {
	function wp_set_object_terms($object_id, $terms, $taxonomy, $append = false)
	{
		FakeWp::$terms[] = [(int) $object_id, $terms, (string) $taxonomy];

		return [];
	}
}
if (!function_exists('apply_filters')) {
	function apply_filters($hook, $value, ...$args)
	{
		FakeWp::$appliedFilters[] = (string) $hook;

		return array_key_exists((string) $hook, FakeWp::$filters) ? FakeWp::$filters[$hook] : $value;
	}
}
if (!function_exists('parse_blocks')) {
	function parse_blocks($content)
	{
		return FakeWp::$parsedBlocks;
	}
}
if (!function_exists('serialize_blocks')) {
	function serialize_blocks($blocks)
	{
		return (string) json_encode($blocks);
	}
}
if (!function_exists('get_posts')) {
	function get_posts($args = null)
	{
		return [];
	}
}
if (!function_exists('get_transient')) {
	function get_transient($key)
	{
		return false;
	}
}
if (!function_exists('set_transient')) {
	function set_transient($key, $value, $expiration = 0)
	{
		return true;
	}
}
if (!function_exists('wp_parse_url')) {
	function wp_parse_url($url, $component = -1)
	{
		return parse_url((string) $url, $component);
	}
}
if (!function_exists('wp_http_validate_url')) {
	function wp_http_validate_url($url)
	{
		return $url;
	}
}
if (!function_exists('wp_remote_get')) {
	function wp_remote_get($url, $args = [])
	{
		return FakeWp::http('wp_remote_get', (string) $url, $args);
	}
}
if (!function_exists('wp_safe_remote_get')) {
	function wp_safe_remote_get($url, $args = [])
	{
		return FakeWp::http('wp_safe_remote_get', (string) $url, $args);
	}
}
if (!function_exists('wp_remote_retrieve_response_code')) {
	function wp_remote_retrieve_response_code($response)
	{
		return is_array($response) ? ($response['response']['code'] ?? '') : '';
	}
}
if (!function_exists('wp_remote_retrieve_header')) {
	function wp_remote_retrieve_header($response, $header)
	{
		return is_array($response) ? ($response['headers'][strtolower((string) $header)] ?? '') : '';
	}
}
if (!function_exists('wp_remote_retrieve_body')) {
	function wp_remote_retrieve_body($response)
	{
		return is_array($response) ? (string) ($response['body'] ?? '') : '';
	}
}
