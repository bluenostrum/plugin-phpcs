# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared PHP_CodeSniffer package (`bluenostrum/plugin-phpcs`): a Composer plugin whose `composer phpcs` command writes a repository's `var/phpcs.xml.dist` from its `composer.json` and runs PHP_CodeSniffer on it, and the `Bluenostrum` standard, custom sniffs enforcing bluenostrum coding conventions on top of the Doctrine Coding Standard. `README.md` documents the consumer side.

## Commands

Every tool runs as a Composer command a sibling bluenostrum plugin provides, each owning its whole command line (no path or option narrows a run): `phpstan`, `psalm`, `phpunit`, `rector` (`--fix` rewrites), `fix` (rector alone here), `lint`, `deps`, `coverage` (CI, 100% of the lines: a line counts only when a test whose `#[CoversClass]` names its class executes it, `@codeCoverageIgnore` disregarded), `infection` (whole tree, CI, 100% MSI; `--diff` the files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`. Composer never loads a root package as a plugin, so this repository's own `phpcs` and `phpcbf` scripts run the package's command on the repository itself through `tests/Composer/run.php` (Composer's application with the plugin's commands added), which writes `var/phpcs.xml.dist` as in a consumer; the sniff fixtures are excluded under `extra.bluenostrum.phpcs`. A scoped run by hand goes to the tool itself on the configuration the commands write under `var/`: `vendor/bin/phpstan analyse -c var/phpstan.neon src/Bluenostrum/Sniffs`, `vendor/bin/psalm -c var/psalm.xml src/Bluenostrum/Sniffs`, `vendor/bin/phpunit -c var/phpunit.xml tests/Sniffs`, `vendor/bin/phpcbf --standard=var/phpcs.xml.dist src/Bluenostrum/Sniffs`.

The tools read this repository's additions from `extra.bluenostrum` in `composer.json` (`psalm.stubs`, and `dependency-analyser.ignore`, each entry scoped to paths with a reason); the other tools read `.php` files only, so they never see the `.inc` sniff fixtures; the sibling plugins write the files they run on under `var/` on every run, so the root holds no tool file. The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`; `extra.bluenostrum.captainhook.verify` adds `composer phpcs`, the own script, to `verify`.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `composer verify` | `doctor`, then every tool in parallel; prints only failed logs and a summary line (`VERIFY_VERBOSE=1` for all) | An answer without a stamp |
| `composer pre-commit` | `verify`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `composer pre-push` | `verify`, same stamp rule under its own stamp | Push hook |
| `composer ci` | Every tool serially, then `coverage` and full Infection | CI (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with scoped runs of the tools, then run `composer pre-commit` once. Every step passes with zero errors.

## Architecture

### Directory Structure

- `src/Bluenostrum/ruleset.xml` — The `Bluenostrum` standard: includes the Doctrine Coding Standard, registers the sniffs, and sets the complexity and size ceilings (cyclomatic and cognitive complexity 12, nesting 4, 60-line functions, 450-line files) for production code, excluding `tests/`, `bin/` and `resources/` and, for file length, `Entity/`. A consumer's written `var/phpcs.xml.dist` refers to it by path
- `src/Bluenostrum/Standard.php` — `Standard::RULESET`, the path of `ruleset.xml` beside it, which `Configuration` applies unless a test hands it another file
- `src/Bluenostrum/Sniffs/` — Sniff classes under the `Bluenostrum\Sniffs` namespace, grouped by category (`Attributes`, `Classes`, `Enums`, `Formatting`, `Webmozart`)
- `src/Bluenostrum/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability and `PhpcsCommand`: `composer phpcs` writes the project's `var/phpcs.xml.dist` through `Configuration::write()` (exit 2 with the settings problems, before writing, when `Settings` refuses them), then runs `phpcs -s --colors --cache --standard=var/phpcs.xml.dist`, or `phpcbf` with `--fix`, with `XDEBUG_MODE=off`; no argument or option a project could narrow the run with. It takes an optional `ProcessExecutor`, for the tests; Composer's own runs the tool otherwise. `Plugin` provides the command and nothing else: nothing is written at install time. `extra.bluenostrum.plugin` in `composer.json` declares the command and the settings key to `bluenostrum/plugin-captainhook`. `composer/composer` and `symfony/console` are dev requirements, for the analysis and the tests: Composer provides its own classes and `symfony/console` to a plugin at run time
- `src/Bluenostrum/Configuration/` — `@internal`. The project's `composer.json` is read through `bluenostrum/plugin-composer`'s `Project`, the reading every bluenostrum tool plugin shares. `Codebase::at()` wraps it (refusing a root without a readable `composer.json` with this package's own message first) with the paths the run checks (every `autoload` and `autoload-dev` entry and `bin/`, `config/` and `public/`, never one in the vendor directory, as `bluenostrum/plugin-rector` analyses them), relative and absolute; the vendor directory is `config.vendor-dir` resolved as an autoload entry is, an absolute one or one beside the root honoured, unlike the shared `Project::vendor()`. `Settings` validates `extra.bluenostrum.phpcs` into `Exclusion`s or throws plugin-composer's `InvalidSettings` ("weakens the PHP_CodeSniffer configuration") with every problem at once, collected in plugin-composer's `Problems`: an exclusion names a reason and paths whose non-wildcard prefix exists and lies strictly inside a checked path, never covering one whole, and the sniff codes it leaves out there, or none for every sniff. plugin-composer's `SharedExclusions` validates and expands `extra.bluenostrum.exclude`, the paths every bluenostrum tool plugin leaves alone, with the rules and messages every plugin shares; what it matches becomes one literal `Exclusion` without sniffs after those of `phpcs`, its problems after theirs. `Configuration::for()` builds the XML with PHP's `Dom\XMLDocument` (whose `createElement()` cannot fail), written as the XML declaration and the serialised root: the standard's `ruleset.xml` by path (up from `var/` and relative to the root when the package is installed under it, else absolute), a `<file>` per checked path, an `<exclude-pattern>` per path of an exclusion without sniffs (for a literal one, a regular expression anchored at the root's absolute path, `(?-i)` case-sensitive, ending at `/` or the end, every character but `[A-Za-z0-9_/-]` written `\xHH` so PHP_CodeSniffer's `*` and `\,` rewriting cannot touch it; `ConfigurationTest` checks it through PHP_CodeSniffer's own `FileList`), and `<rule ref="SNIFF"><exclude-pattern>` for one with sniffs; PHP_CodeSniffer resolves `<file>` and a path reference against the ruleset's own directory, so both are written one level up (`../src`), while an exclude pattern matches the full file path and stays as given. `Configuration::write()` puts it at `var/phpcs.xml.dist`, creating `var/` when missing. PHP_CodeSniffer resolves the sniff codes the standard's ruleset names (`Bluenostrum.*`) through the directory of the ruleset it processed, so the standard needs no `installed_paths` entry in a consumer; Doctrine and Slevomat still come through `dealerdirect/phpcodesniffer-composer-installer`
- `tests/Sniffs/` — One test per sniff, mirroring `src/Bluenostrum/Sniffs/`. PHP_CodeSniffer's own autoloader and token constants load through `autoload-dev.files`, its `PHP_CODESNIFFER_*` constants through `extra.bluenostrum.phpunit.const`
- `tests/Fixture/<Sniff>/` — `.inc` input files and their `.inc.fixed` expected output after auto-fixing
- `tests/Configuration/` — `CodebaseTest`, `SettingsTest` (each refusal's exact message, and the exclusions valid settings make) and `ConfigurationTest` (the generated XML) build projects in `TemporaryProject`
- `tests/Composer/` — `PhpcsCommandTest` lays a project out as a consumer installs the package, borrowing this repository's `vendor/bin` and autoloader, and runs the command in process, since coverage follows no child process: Symfony's `CommandTester`, Composer's `Application` attached, the IO a `BufferIO`, Composer from `Factory::create()` on the project's `composer.json`, and `CapturingExecutor`, which runs PHP_CodeSniffer without a terminal and keeps its command lines, the `XDEBUG_MODE` it ran under and its output, gathered in `Ran`; `XDEBUG_MODE` and the working directory are restored after each run. `tests/Composer/run.php` serves only this repository's own `phpcs` and `phpcbf` scripts. `PluginTest` covers the capability

## Dependencies

- The package is published under the MIT licence (`"license": "MIT"`), so its runtime constraints bind every project that installs it, not only the bluenostrum repositories.
- `composer.lock` is committed, so CI and every checkout install the same versions; consumers resolve from `composer.json` and never see it. The CI `lowest-deps` job covers the lower bounds of the production constraints.
- `bluenostrum/plugin-composer` is the one runtime bluenostrum requirement: `Project`, `Problems`, `InvalidSettings` and `SharedExclusions`, the reading of a project every tool plugin shares, from GitHub under the same `CORE_REPO_TOKEN` secret.
- Private Composer repositories, the other dev dependencies from GitHub, which CI reads with the `CORE_REPO_TOKEN` secret: `bluenostrum/plugin-captainhook`, `bluenostrum/plugin-infection`, `bluenostrum/plugin-phpstan` and `bluenostrum/plugin-rector`. Every other dependency comes from Packagist.

## Commits

Conventional commits, validated by CaptainHook. Scopes in use: `deps`, `rector`. No self-credit.

## Development Standards

- `declare(strict_types=1)` everywhere
- The `Bluenostrum` standard this package ships, checked against its own source
- PHPStan level max with the shared rules of `bluenostrum/plugin-phpstan`, Psalm level 1
- 100% line coverage and 100% mutation score; a branch the token stream makes unreachable is restructured away rather than left uncovered
- Rector from the `bluenostrum/plugin-rector` preset
