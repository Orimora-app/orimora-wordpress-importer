<?php

declare(strict_types=1);

// The plugin's source files guard with `defined('ABSPATH') || exit;` so they
// cannot run outside WordPress. For WP-free unit tests (e.g. SignatureVerifier)
// we define it here before the autoloader pulls those files in.
defined('ABSPATH') || define('ABSPATH', true);

// Minimal shims for the handful of WordPress escaping/encoding helpers the
// content converter calls, so it can be unit-tested without a WP runtime.
// Guarded with function_exists so a real WP test harness never redeclares them.
if (!function_exists('esc_html')) {
	function esc_html($text)
	{
		return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
	}
}
if (!function_exists('esc_attr')) {
	function esc_attr($text)
	{
		return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
	}
}
if (!function_exists('esc_url')) {
	function esc_url($url)
	{
		return (string) $url;
	}
}
if (!function_exists('wp_json_encode')) {
	function wp_json_encode($data, $options = 0, $depth = 512)
	{
		return json_encode($data, $options, $depth);
	}
}
if (!function_exists('wp_kses_post')) {
	// Minimal stand-in for the core/html fallback path: strip <script>/<iframe>.
	// The real sanitizer is WordPress's wp_kses_post at runtime.
	function wp_kses_post($content)
	{
		return preg_replace('#<(script|iframe)\b[^>]*>.*?</\1>#is', '', (string) $content);
	}
}
if (!function_exists('sanitize_text_field')) {
	// Minimal stand-in: strip tags, collapse whitespace, trim. The real
	// WordPress sanitizer does more, but this suffices for the mapping-row tests.
	function sanitize_text_field($str)
	{
		$str = strip_tags((string) $str);
		$str = preg_replace('/[\r\n\t ]+/', ' ', $str);
		return trim((string) $str);
	}
}

require __DIR__ . '/../vendor/autoload.php';
