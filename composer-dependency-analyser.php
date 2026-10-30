<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

// PHP_CodeSniffer loads its classes through its own autoloader, not
// Composer's, so the analyser can neither resolve them nor see the package
// used. Both are the price of that autoloader, not a missing dependency.
$config->ignoreUnknownClassesRegex('~^PHP_CodeSniffer\\\\~');
$config->ignoreErrorsOnPackage('squizlabs/php_codesniffer', [ErrorType::UNUSED_DEPENDENCY]);

// Bluenostrum/ruleset.xml includes the Doctrine standard by name; no PHP
// code references it, so the analyser cannot see the use.
$config->ignoreErrorsOnPackage('doctrine/coding-standard', [ErrorType::UNUSED_DEPENDENCY]);

// AssertSniff matches calls to Webmozart\Assert\Assert in the code it sniffs
// and only names the class through ::class, which never autoloads it.
$config->ignoreErrorsOnPackageAndPath(
    'webmozart/assert',
    __DIR__ . '/Bluenostrum/Sniffs/Webmozart/AssertSniff.php',
    [ErrorType::DEV_DEPENDENCY_IN_PROD],
);

return $config;
