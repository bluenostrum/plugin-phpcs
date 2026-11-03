# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Releases before 1.12.1 are not recorded here; their tags and commits on GitHub describe them.

## [Unreleased]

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

[Unreleased]: https://github.com/bluenostrum/plugin-phpcs/compare/1.14.0...HEAD
[1.14.0]: https://github.com/bluenostrum/plugin-phpcs/compare/1.13.0...1.14.0
[1.13.0]: https://github.com/bluenostrum/plugin-phpcs/compare/1.12.1...1.13.0
[1.12.1]: https://github.com/bluenostrum/plugin-phpcs/compare/1.12.0...1.12.1
