# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Releases before 1.12.1 are not recorded here; their tags and commits on GitHub describe them.

## [Unreleased]

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.0`, and the repository develops against the other bluenostrum plugins' public releases.

## [3.0.0] - 2026-12-17

### Added

- The package metadata names its homepage, issue tracker, source and security policy, and keywords for Packagist search.

### Changed

- Released publicly on Packagist under the MIT licence; it was proprietary.
- Every dependency installs from Packagist: the bluenostrum.com Composer repository is gone, and CI needs no private access token.
- Requires `bluenostrum/plugin-composer` `^1.2.1 || ^2.0`: 2.0.0 is the same code as 1.2.1, released under the MIT licence.

## [2.2.1] - 2026-12-11

### Changed

- Requires `bluenostrum/plugin-composer` `^1.2.0`, up from `^1.1.0`. The lock moves `slevomat/coding-standard` to 8.32.0, which the standard is tested against; what the sniffs report and fix does not change.
- The development requirements rise to the bluenostrum plugins' PHP 8.6 releases (`bluenostrum/plugin-captainhook` `^2.4.0`, `bluenostrum/plugin-dependency-analyser` `^2.3.0`, `bluenostrum/plugin-infection` `^2.1.0`, `bluenostrum/plugin-phpstan` `^2.6.0`, `bluenostrum/plugin-phpunit` `^1.3.0`, `bluenostrum/plugin-rector` `^2.3.1`), with `symfony/console` `^8.2.1` and `webmozart/assert` `^2.6`.
- CI runs on `actions/checkout` v7 and `actions/cache` v6.

### Security

- `composer/composer`, a development requirement, is `^2.11.4`, which fixes GHSA-9hpw-685q-356f and GHSA-374h-4mh9-7rpm.

## [2.2.0] - 2026-11-20

### Changed

- Requires PHP 8.6 (`^8.6`), up from 8.5.12; CI runs on 8.6.

## [2.1.2] - 2026-11-12

### Changed

- `composer phpcs` takes an optional `ProcessExecutor`, so a test runs it in process and reads PHP_CodeSniffer's output; Composer's own runs the tool otherwise. The command's tests run in process, since coverage follows no child process, and the package is covered to the line under the `composer coverage` of `bluenostrum/plugin-phpunit` 1.2, which `composer ci` runs.
- `Configuration` builds `var/phpcs.xml.dist` with PHP's `Dom\XMLDocument` in place of `DOMDocument`, whose `createElement()` cannot fail; the written file does not change.
- `Bluenostrum.Webmozart.Assert`, `Bluenostrum.Enums.EnumCaseOrder`, `Bluenostrum.Enums.EnumCaseSpacing` and `Bluenostrum.Enums.EnumCaseUppercase` drop checks the token stream makes unreachable or redundant; what they report does not change.
- `symfony/console` replaces `symfony/process` among the dev requirements, for the command tests.

### Fixed

- `Bluenostrum.Attributes.RequireMultiLineArguments` ends an arrow function argument at the comma or parenthesis after its body. An attribute holding one, such as `#[Assert\Callback(static fn (int $a): int => $a, 'validate')]`, went unreported, the arrow function swallowing the arguments after it, and one in the last position broke the fix and stopped the run; both are now reported and fixed like any other argument.

## [2.1.1] - 2026-11-05

### Changed

- The package requires `bluenostrum/plugin-composer` and reads the project through it: `composer.json`, the settings problems and `extra.bluenostrum.exclude` come from the one copy every tool plugin shares, in place of this package's own `Project` reading and `InvalidSettings` and its own validation of the shared exclusions. Every message stays as it was, and so do the paths `composer phpcs` checks and the `var/phpcs.xml.dist` it writes.
- `Codebase` reads `composer.json` through `bluenostrum/plugin-composer`'s `Values`, which needs `^1.1`, in place of the package's own copies; the paths checked do not change.

## [2.1.0] - 2026-11-04

### Added

- `extra.bluenostrum.exclude`, the paths every bluenostrum tool leaves out as no code to check, listed once for all of them: each entry names `paths` and a `reason`, a `*` in a path matching within one segment and the only wildcard. Every file or directory a path matches becomes an `<exclude-pattern>` of the written ruleset, after the exclusions of `phpcs.exclude`, which keeps working unchanged; the pattern is anchored at the root's absolute path and ends at a `/` or the path's end, case-sensitively, so excluding `tests/Fixture` leaves `tests/FixtureTest.php`, `tests/Fixtures/` and `src/tests/Fixture` checked. The command refuses, with every problem at once and after those of `phpcs.exclude`, an exclude that is no list, an entry that is no object of `paths` and `reason`, an unknown field, a path that is absolute, climbs out with `..`, is the whole project or matches nothing, and one covering `bin`, `public`, `src` or `tests`: matching the directory itself or every file and directory directly inside it, dotfiles included.

## [2.0.0] - 2026-11-04

### Changed

- The package is a Composer plugin providing `composer phpcs`: it writes the repository's `var/phpcs.xml.dist` from `composer.json` (the `Bluenostrum` standard through this package's `ruleset.xml` by path, a `<file>` per checked path, the repository's exclusions, every path one level up since PHP_CodeSniffer resolves them against the file's directory) and runs PHP_CodeSniffer on it, or phpcbf with `--fix`. The file lives under `var/`, which every bluenostrum repository ignores in git, so the root holds no tool file and nothing needs a `.gitignore` entry; an editor integration points at `var/phpcs.xml.dist`. Nothing is written at install time. The command line is the package's, so nothing narrows the run; a repository deletes its `phpcs.xml.dist` and its `phpcs` and `phpcbf` scripts and allows the plugin in `config.allow-plugins`. `extra.bluenostrum.plugin` declares the command and the settings key to `bluenostrum/plugin-captainhook`.
- A repository's exclusions move from `phpcs.xml.dist` to `extra.bluenostrum.phpcs.exclude` in `composer.json`: each entry names a reason, the paths it covers and, to leave some sniffs out only, their codes. The command refuses, with every problem at once, an exclusion without a reason or paths, a path outside the project, missing, in no checked path or covering one whole, a pattern that starts at all of one, and a code that is no sniff; PHP_CodeSniffer then does not run.
- The package's type is `composer-plugin`, no longer `phpcodesniffer-standard`: the generated file refers to the standard by path, so no installer registers it; `dealerdirect/phpcodesniffer-composer-installer` still registers Doctrine and Slevomat. `ext-dom` is a requirement, for the generated file.
- `ProjectPaths` is `Project`, which also reads the settings.
- The repository itself takes the other tools from the sibling plugins at 2.0, as its consumers do: the scripts and the hand-written `phpstan.neon` and `rector.php` are gone, with the sniff fixtures skipped under `extra.bluenostrum.rector` instead; its own `phpcs` and `phpcbf` scripts run the package's command on the repository itself, so the hand-written root `phpcs.xml.dist` is gone too, its fixture exclusion moved under `extra.bluenostrum.phpcs`.
- The repository runs Psalm through `bluenostrum/plugin-psalm`: `psalm.xml` is gone, and what it added to the shared configuration lives under `extra.bluenostrum.psalm` in `composer.json`. The plugin brings Psalm 7 itself, so `vimeo/psalm` leaves `require-dev`.
- The repository runs PHPUnit through `bluenostrum/plugin-phpunit`: `phpunit.xml.dist` is gone, its suites and settings live under `extra.bluenostrum.phpunit` in `composer.json`, and the plugin brings PHPUnit itself, so `phpunit/phpunit` leaves `require-dev`.

### Removed

- `Bluenostrum.Configuration.ConfigurationGuard` and the `ConfigurationGuard`, `ConfigurationAudit`, `ConfigurationReference`, `CoverageAudit` and `MessageCode` classes: with the configuration generated by the package and the exclusions validated as they are read, there is no weaker configuration left to detect.

## [1.14.0] - 2026-11-03

### Added

- `Bluenostrum.Formatting.StatementSpacing` requires, and fixes, a blank line after a statement that assigns to a variable or calls a method, before the next statement: `$object->methodCall();`, a blank line, then `$object->anotherMethodCall();`. Methods chained in one statement are one statement, and instance, nullsafe and static calls all count; function calls do not. With no two assignments adjacent, `Generic.Formatting.MultipleStatementAlignment` has nothing to align, so each assignment operator keeps a single space. A comment on the statement's line stays with it, the last statement of a block needs no blank line before `}`, and statements in a control structure's condition and property and constant declarations are left alone.

### Removed

- `Bluenostrum.Formatting.AssignmentAlignment`, which 1.13.0 added, gives way to `Bluenostrum.Formatting.StatementSpacing`, and `Generic.Formatting.MultipleStatementAlignment` runs with Doctrine's settings again, without `maxPadding` 2. `phpcbf` adds the blank lines the new sniff requires, on top of those 1.13.0 added.

## [1.13.0] - 2026-11-03

### Added

- `Bluenostrum.Configuration.ConfigurationGuard` stops PHP_CodeSniffer, before it checks a file and with its process error, when the configuration a project gives it is weaker than the `Bluenostrum` standard alone. It runs when PHP_CodeSniffer registers it and rebuilds the run's standards without the command line, then compares them with the standard alone:
  - every sniff of the standard runs, with the properties the standard gives it, and no code of the standard gets a lower severity; more sniffs are fine;
  - no `<arg>` hides findings, narrows the sniffs or the files, and no `ignore_*_on_exit` setting keeps findings from failing the run;
  - a `<file>` entry covers every project path holding a file to check: the `autoload` and `autoload-dev` entries of `composer.json` and `bin/`, `config/` and `public/`, outside the vendor directory;
  - no exclusion, alone or with others, leaves every file of a project path out, or a sniff or message of the standard out of all of one, beyond what the standard leaves out itself; exclusions are judged on the files of each path, through PHP_CodeSniffer's own `Filter` and pattern matching.

  What the command line adds belongs to the run. See the README.
- `Bluenostrum.Formatting.AssignmentAlignment` requires a blank line before an assignment that the consecutive assignments above it could align only with more than 2 spaces before its operator, and fixes it: `$root      = …` under `$directory = …` becomes `$root = …` after a blank line.

### Changed

- `Generic.Formatting.MultipleStatementAlignment` runs with `maxPadding` 2, so an assignment that would need more than 2 spaces to align starts a group of its own, with a single space. Together with `Bluenostrum.Formatting.AssignmentAlignment`, `phpcbf` rewrites the wider alignments of an existing codebase.

- This repository's `phpcs.xml.dist` no longer exempts `tests/` from `Generic.Files.LineLength`, which the guard reports; the five long test lines are wrapped.
- `symfony/process` is a dev requirement, for the test that runs PHP_CodeSniffer against a weakened configuration.

## [1.12.1] - 2026-11-02

### Changed

- The sniffs read the token stack through the internal `Bluenostrum\Helpers\TokenStack`, which checks the type of every token field it reads, so a malformed token raises an `UnexpectedValueException` or `OutOfBoundsException` instead of being read as `null`. What the sniffs report and fix is unchanged.

[Unreleased]: https://github.com/bluenostrum/plugin-phpcs/compare/3.0.0...HEAD
[3.0.0]: https://github.com/bluenostrum/plugin-phpcs/compare/2.2.1...3.0.0
[2.2.1]: https://github.com/bluenostrum/plugin-phpcs/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/bluenostrum/plugin-phpcs/compare/2.1.2...2.2.0
[2.1.2]: https://github.com/bluenostrum/plugin-phpcs/compare/2.1.1...2.1.2
[2.1.1]: https://github.com/bluenostrum/plugin-phpcs/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/bluenostrum/plugin-phpcs/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/bluenostrum/plugin-phpcs/compare/1.14.0...2.0.0
[1.14.0]: https://github.com/bluenostrum/plugin-phpcs/compare/1.13.0...1.14.0
[1.13.0]: https://github.com/bluenostrum/plugin-phpcs/compare/1.12.1...1.13.0
[1.12.1]: https://github.com/bluenostrum/plugin-phpcs/compare/1.12.0...1.12.1
