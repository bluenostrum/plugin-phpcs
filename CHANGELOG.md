# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Releases before 1.12.1 are not recorded here; their tags and commits on GitHub describe them.

## [Unreleased]

## [1.12.1] - 2026-11-02

### Changed

- The sniffs read the token stack through the internal `Bluenostrum\Helpers\TokenStack`, which checks the type of every token field it reads, so a malformed token raises an `UnexpectedValueException` or `OutOfBoundsException` instead of being read as `null`. What the sniffs report and fix is unchanged.

[Unreleased]: https://github.com/bluenostrum/plugin-phpcs/compare/1.12.1...HEAD
[1.12.1]: https://github.com/bluenostrum/plugin-phpcs/compare/1.12.0...1.12.1
