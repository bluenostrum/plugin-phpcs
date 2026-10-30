# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is a PHP_CodeSniffer standard (`bluenostrum/plugin-phpcs`) providing custom sniffs that enforce bluenostrum coding conventions on top of the Doctrine Coding Standard. Consumers require it as a dev dependency and reference the `Bluenostrum` standard from their `phpcs.xml.dist`.

## Commands

A composer script runs one tool and passes arguments through (`composer phpstan -- Bluenostrum/Sniffs`): `phpstan`, `psalm`, `phpunit`, `phpcs`, `phpcbf`, `rector` (dry run), `fix` (rector then phpcbf), `lint`, `deps` (configured in `composer-dependency-analyser.php`), `coverage`. Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`.

The pipelines and the git hooks come from `bluenostrum/plugin-captainhook` (`extra.captainhook.config` in `composer.json`). This repository runs the package's default pipelines, so `composer.json` declares no `extra.bluenostrum-pipeline`.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `vendor/bin/bluenostrum-pipeline check` | Every tool in parallel; prints only failed logs and a summary line (`CHECK_VERBOSE=1` for all) | An answer without a stamp |
| `vendor/bin/bluenostrum-pipeline pre-commit` | `check`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `vendor/bin/bluenostrum-pipeline pre-push` | `check`, same stamp rule under its own stamp | Push hook |
| `vendor/bin/bluenostrum-pipeline ci` | Every tool serially | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

## Validation Loop

Iterate with the scoped composer scripts, then run `vendor/bin/bluenostrum-pipeline pre-commit` once. Every step passes with zero errors.

## Architecture

### Directory Structure

- `Bluenostrum/ruleset.xml` — The `Bluenostrum` standard: includes the Doctrine Coding Standard and registers the sniffs
- `Bluenostrum/Sniffs/` — Sniff classes under the `Bluenostrum\Sniffs` namespace, grouped by category (`Attributes`, `Classes`, `Enums`, `Webmozart`)
- `tests/Sniffs/` — One test per sniff, mirroring `Bluenostrum/Sniffs/`
- `tests/Fixture/<Sniff>/` — `.inc` input files and their `.inc.fixed` expected output after auto-fixing

## Dependencies

- The package is private (`"license": "proprietary"`) and installed only by bluenostrum repositories, so constraints may be raised freely.
- `composer.lock` is committed, so CI and every checkout install the same versions; consumers resolve from `composer.json` and never see it. The CI `lowest-deps` job covers the lower bounds of the production constraints.
- One private Composer repository: `bluenostrum/plugin-captainhook`, a dev dependency from GitHub, which CI reads with the `CORE_REPO_TOKEN` secret. Every other dependency comes from Packagist.

## Commits

Conventional commits, validated by CaptainHook. Scopes in use: `deps`, `rector`. No self-credit.

## Development Standards

- PHP 8.5.12+ with strict types
- Doctrine Coding Standard compliance
- PHPStan level max, Psalm level 1
