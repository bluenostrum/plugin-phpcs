<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

// src/Bluenostrum/ruleset.xml includes the Doctrine standard by name; no PHP
// code references it, so the analyser cannot see the use.
$config->ignoreErrorsOnPackage('doctrine/coding-standard', [ErrorType::UNUSED_DEPENDENCY]);

// AssertSniff matches calls to Webmozart\Assert\Assert in the code it sniffs
// and only names the class through ::class, which never autoloads it.
$config->ignoreErrorsOnPackageAndPath(
    'webmozart/assert',
    __DIR__ . '/src/Bluenostrum/Sniffs/Webmozart/AssertSniff.php',
    [ErrorType::DEV_DEPENDENCY_IN_PROD],
);

return $config;
