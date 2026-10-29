# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is a PHP_CodeSniffer standard (`bluenostrum/plugin-phpcs`) providing custom sniffs that enforce bluenostrum coding conventions on top of the Doctrine Coding Standard. Consumers require it as a dev dependency and reference the `Bluenostrum` standard from their `phpcs.xml.dist`.

## Common Development Commands

- **Run All Checks**: `composer dev:test` (audit, lint, PHPCS, Rector dry-run, PHPStan, Psalm, PHPUnit)
- **Unit Tests**: `composer dev:phpunit`
- **Static Analysis**: `composer dev:phpstan` and `composer dev:psalm`
- **Code Style Check**: `composer dev:phpcs`
- **Auto-fix Code**: `composer dev:fix`
- **Linting**: `composer dev:lint`

## Validation Loop

`composer dev:test`. Every step passes with zero errors. CI runs the same command on PHP 8.5 (`.github/workflows/test.yml`).

## Architecture

### Directory Structure

- `Bluenostrum/ruleset.xml` — The `Bluenostrum` standard: includes the Doctrine Coding Standard and registers the sniffs
- `Bluenostrum/Sniffs/` — Sniff classes under the `Bluenostrum\Sniffs` namespace, grouped by category (`Attributes`, `Classes`, `Enums`, `Webmozart`)
- `tests/Sniffs/` — One test per sniff, mirroring `Bluenostrum/Sniffs/`
- `tests/Fixture/<Sniff>/` — `.inc` input files and their `.inc.fixed` expected output after auto-fixing

## Dependencies

- The package is private (`"license": "proprietary"`) and installed only by bluenostrum repositories, so constraints may be raised freely.
- `composer.lock` is not committed (it is in `.gitignore`); dependency updates change `composer.json` only.
- No private Composer repositories: every dependency comes from Packagist.

## Commits

Conventional commits, validated by CaptainHook. Scopes in use: `deps`, `rector`. No self-credit.

## Development Standards

- PHP 8.5.12+ with strict types
- Doctrine Coding Standard compliance
- PHPStan level max, Psalm level 1
