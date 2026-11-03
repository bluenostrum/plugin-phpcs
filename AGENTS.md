# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared PHP_CodeSniffer package (`bluenostrum/plugin-phpcs`): a Composer plugin whose `composer phpcs` command generates a repository's `phpcs.xml.dist` from its `composer.json` and runs PHP_CodeSniffer on it, and the `Bluenostrum` standard, custom sniffs enforcing bluenostrum coding conventions on top of the Doctrine Coding Standard. `README.md` documents the consumer side.

## Commands

A composer script runs one tool and passes arguments through (`composer phpstan -- src/Bluenostrum/Sniffs`): `phpstan`, `psalm`, `phpunit`, `phpcs`, `phpcbf`, `rector` (dry run), `fix` (rector then phpcbf), `lint`, `deps` (the shared configuration of `bluenostrum/plugin-dependency-analyser`, with the ignores under `extra.bluenostrum.dependency-analyser` in `composer.json`), `coverage`, `infection` (whole tree, 100% MSI, with the shared configuration of `bluenostrum/plugin-infection`) and `infection-diff` (files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`. Composer never loads a root package as a plugin, so this repository runs PHP_CodeSniffer through its `phpcs` script on its own hand-written `phpcs.xml.dist`, whose `<config name="installed_paths">` names `src/` beside Doctrine and Slevomat, relative to `vendor/squizlabs/php_codesniffer` as PHP_CodeSniffer resolves it: the package is no `phpcodesniffer-standard` any more, so no installer registers it.

The pipelines and the git hooks come from `bluenostrum/plugin-captainhook` (`extra.captainhook.config` in `composer.json`). This repository runs the package's default pipelines, except `ci`, which `extra.bluenostrum.captainhook.ci` in `composer.json` extends with `composer infection`.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `vendor/bin/bluenostrum-dev check` | Every tool in parallel; prints only failed logs and a summary line (`CHECK_VERBOSE=1` for all) | An answer without a stamp |
| `vendor/bin/bluenostrum-dev pre-commit` | `check`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `vendor/bin/bluenostrum-dev pre-push` | `check`, same stamp rule under its own stamp | Push hook |
| `vendor/bin/bluenostrum-dev ci` | Every tool serially, then full Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

## Validation Loop

Iterate with the scoped composer scripts, kill every surviving mutant with `composer infection-diff`, then run `vendor/bin/bluenostrum-dev pre-commit` once. Every step passes with zero errors.

## Architecture

### Directory Structure

- `src/Bluenostrum/ruleset.xml` — The `Bluenostrum` standard: includes the Doctrine Coding Standard, registers the sniffs, and sets the complexity and size ceilings (cyclomatic and cognitive complexity 12, nesting 4, 60-line functions, 450-line files) for production code, excluding `tests/`, `bin/` and `resources/` and, for file length, `Entity/`. A consumer's generated `phpcs.xml.dist` refers to it by path
- `src/Bluenostrum/Sniffs/` — Sniff classes under the `Bluenostrum\Sniffs` namespace, grouped by category (`Attributes`, `Classes`, `Enums`, `Formatting`, `Webmozart`)
- `src/Bluenostrum/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability and `PhpcsCommand`: `composer phpcs` writes the project's `phpcs.xml.dist` through `Configuration::write()` (exit 2 with the settings problems, before writing, when `Settings` refuses them), then runs `phpcs -s --colors --cache --standard=phpcs.xml.dist`, or `phpcbf` with `--fix`, with `XDEBUG_MODE=off`; no argument or option a project could narrow the run with. `Plugin` also regenerates the file after every `composer install` and `composer update`, warning instead of failing on refused settings, so an editor finds it. `extra.bluenostrum.plugin` in `composer.json` declares the command, the settings key and the generated file to `bluenostrum/plugin-captainhook`. `composer/composer` is a dev requirement, for the analysis and the tests: Composer provides its own classes and `symfony/console` to a plugin at run time
- `src/Bluenostrum/Configuration/` — `@internal`. `Project` reads a project's `composer.json`: the paths the run checks (every `autoload` and `autoload-dev` entry and `bin/`, `config/` and `public/`, never one in the vendor directory, as `bluenostrum/plugin-rector` analyses them), relative and absolute, and the settings under `extra.bluenostrum.phpcs`. `Settings` validates them into `Exclusion`s or throws `InvalidSettings` with every problem at once: an exclusion names a reason and paths whose non-wildcard prefix exists and lies strictly inside a checked path, never covering one whole, and the sniff codes it leaves out there, or none for every sniff. `Configuration::for()` builds the `phpcs.xml.dist` XML with `DOMDocument`: the standard's `ruleset.xml` by path (relative to the root when the package is installed under it), a `<file>` per checked path, an `<exclude-pattern>` per path of an exclusion without sniffs, and `<rule ref="SNIFF"><exclude-pattern>` for one with sniffs. PHP_CodeSniffer resolves the sniff codes the standard's ruleset names (`Bluenostrum.*`) through the directory of the ruleset it processed, so the standard needs no `installed_paths` entry in a consumer; Doctrine and Slevomat still come through `dealerdirect/phpcodesniffer-composer-installer`
- `tests/Sniffs/` — One test per sniff, mirroring `src/Bluenostrum/Sniffs/`. PHP_CodeSniffer's own autoloader and token constants load through `autoload-dev.files`, its `PHP_CODESNIFFER_*` constants through `phpunit.xml.dist`
- `tests/Fixture/<Sniff>/` — `.inc` input files and their `.inc.fixed` expected output after auto-fixing
- `tests/Configuration/` — `ProjectTest`, `SettingsTest` (each refusal's exact message, and the exclusions valid settings make) and `ConfigurationTest` (the generated XML) build projects in `TemporaryProject`
- `tests/Composer/` — `PhpcsCommandTest` lays a project out as a consumer installs the package, borrowing this repository's `vendor/bin` and autoloader, and runs the command through `tests/Composer/run.php`, Composer's application with the plugin's commands added; `PluginTest` covers the capability and the install event

## Dependencies

- The package is private (`"license": "proprietary"`) and installed only by bluenostrum repositories, so constraints may be raised freely.
- `composer.lock` is committed, so CI and every checkout install the same versions; consumers resolve from `composer.json` and never see it. The CI `lowest-deps` job covers the lower bounds of the production constraints.
- Private Composer repositories, all dev dependencies from GitHub, which CI reads with the `CORE_REPO_TOKEN` secret: `bluenostrum/plugin-captainhook`, `bluenostrum/plugin-infection`, `bluenostrum/plugin-phpstan` and `bluenostrum/plugin-rector`. Every other dependency comes from Packagist.

## Commits

Conventional commits, validated by CaptainHook. Scopes in use: `deps`, `rector`. No self-credit.

## Development Standards

- PHP 8.5.12+ with strict types
- The `Bluenostrum` standard this package ships, checked against its own source
- PHPStan level max with the shared rules of `bluenostrum/plugin-phpstan`, Psalm level 1
- Rector from the `bluenostrum/plugin-rector` preset
