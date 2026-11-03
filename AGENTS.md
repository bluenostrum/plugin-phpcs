# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is a PHP_CodeSniffer standard (`bluenostrum/plugin-phpcs`) providing custom sniffs that enforce bluenostrum coding conventions on top of the Doctrine Coding Standard. Consumers require it as a dev dependency and reference the `Bluenostrum` standard from their `phpcs.xml.dist`.

## Commands

A composer script runs one tool and passes arguments through (`composer phpstan -- src/Bluenostrum/Sniffs`): `phpstan`, `psalm`, `phpunit`, `phpcs`, `phpcbf`, `rector` (dry run), `fix` (rector then phpcbf), `lint`, `deps` (the shared configuration of `bluenostrum/plugin-dependency-analyser`, with the ignores under `extra.bluenostrum.dependency-analyser` in `composer.json`), `coverage`, `infection` (whole tree, 100% MSI, with the shared configuration of `bluenostrum/plugin-infection`) and `infection-diff` (files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`.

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

- `src/Bluenostrum/ruleset.xml` — The `Bluenostrum` standard: includes the Doctrine Coding Standard, registers the sniffs, and sets the complexity and size ceilings (cyclomatic and cognitive complexity 12, nesting 4, 60-line functions, 450-line files) for production code, excluding `tests/`, `bin/` and `resources/` and, for file length, `Entity/`. A consumer's `phpcs.xml.dist` adds only its files and path excludes
- `src/Bluenostrum/Sniffs/` — Sniff classes under the `Bluenostrum\Sniffs` namespace, grouped by category (`Attributes`, `Classes`, `Configuration`, `Enums`, `Formatting`, `Webmozart`)
- `src/Bluenostrum/Configuration/` — The configuration guard, `@internal`. `Sniffs/Configuration/ConfigurationGuardSniff` runs `ConfigurationGuard` from `register()`, which `Ruleset::populateTokenListeners()` calls once every ruleset is read; it finds that ruleset through the call stack (the one PHPStan ignore, in `phpstan.neon`) and listens for no token. `ConfigurationReference` builds a ruleset in the same process from a `Config` made without its constructor (which would read the command line and STDIN): the Bluenostrum standard alone, or the run's standards rebuilt without the command line. The reference's config carries the unknown option `--bluenostrum-configuration-reference`, which a real run cannot pass, so its guard stays out of it. `ConfigurationAudit` compares sniffs, properties, severities and `<arg>`/`<config>` settings, and the `<file>` entries against `ProjectPaths` (plugin-rector's paths, read from `composer.json`); `CoverageAudit` judges exclusions on each path's files through PHP_CodeSniffer's own `Filter` and pattern semantics, `MessageCode` giving a code's chain. The guard stops the run with a `DeepExitException` and PHP_CodeSniffer's process error.
- `tests/Sniffs/` — One test per sniff, mirroring `src/Bluenostrum/Sniffs/`. PHP_CodeSniffer's own autoloader and token constants load through `autoload-dev.files`, its `PHP_CODESNIFFER_*` constants through `phpunit.xml.dist`
- `tests/Fixture/<Sniff>/` — `.inc` input files and their `.inc.fixed` expected output after auto-fixing
- `tests/Configuration/` — The guard's tests: `ConfigurationGuardTest` writes a `phpcs.xml.dist` into a `TemporaryProject` and builds its ruleset from the project's root, as a run does, asserting the whole message, and runs `vendor/bin/phpcs` once. A test building a ruleset with the whole standard and no `--sniffs` runs the guard, so it needs a project directory with a `composer.json`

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
