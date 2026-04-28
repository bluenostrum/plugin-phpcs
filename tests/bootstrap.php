<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../vendor/squizlabs/php_codesniffer/autoload.php';

// phpcs constants normally set by Runner — define them for test harness.
if (! defined('PHP_CODESNIFFER_VERBOSITY')) {
    define('PHP_CODESNIFFER_VERBOSITY', 0);
}

if (! defined('PHP_CODESNIFFER_CBF')) {
    define('PHP_CODESNIFFER_CBF', false);
}

// Load custom token definitions (T_DOC_COMMENT_WHITESPACE, etc.).
require_once __DIR__ . '/../vendor/squizlabs/php_codesniffer/src/Util/Tokens.php';
