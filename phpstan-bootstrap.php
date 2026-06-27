<?php

/**
 * PHPStan-only bootstrap. Declares the plugin's runtime define()d constants
 * (set in orimora-sync.php at load) and the optional wp-config overrides, so
 * static analysis can resolve them. These are GLOBAL constants — a wrong
 * *namespaced* reference (e.g. Orimora\Sync\ORIMORA_SYNC_URL) is still reported
 * as not found, which is the regression we want to keep catching.
 *
 * Not shipped in the release zip.
 */

declare(strict_types=1);

defined('ORIMORA_SYNC_FILE') || define('ORIMORA_SYNC_FILE', '');
defined('ORIMORA_SYNC_URL') || define('ORIMORA_SYNC_URL', '');
defined('ORIMORA_SYNC_BASE_URL') || define('ORIMORA_SYNC_BASE_URL', '');
defined('ORIMORA_SYNC_TOKEN') || define('ORIMORA_SYNC_TOKEN', '');
