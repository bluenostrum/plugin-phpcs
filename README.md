# bluenostrum/plugin-phpcs

A PHP_CodeSniffer standard, `Bluenostrum`: the Doctrine Coding Standard, the bluenostrum sniffs,
and complexity and size ceilings for production code. Use it two ways: refer to the standard, or
to single sniffs, from your own `phpcs.xml.dist`, or let the `composer phpcs` command run it on a
ruleset it writes from `composer.json`.

## Before you adopt it

The package is published under the MIT licence. It is opinionated by design:

- The standard and its sniffs ask nothing of the project: refer to them and they run on whatever
  paths the project's own ruleset names.
- `composer phpcs` owns the whole ruleset. A project leaves paths out, for every sniff or for the
  sniffs it names, under `extra.bluenostrum.phpcs` in `composer.json`, each with its reason, but no setting
  switches a sniff off for the whole project or raises a ceiling. An existing codebase should
  expect a long first report; `composer phpcs --fix` repairs what the sniffs can.
- It works on its own: require it and run `composer phpcs`. With
  `bluenostrum/plugin-captainhook`, it also runs in the shared `composer verify` pipeline and git
  hooks.
- It needs PHP 8.6 and Composer 2.6 or later.

## Installation

```bash
composer require --dev bluenostrum/plugin-phpcs
```

The package is a Composer plugin; allow it in `config.allow-plugins`, through the
`bluenostrum/plugin-*` pattern that covers every bluenostrum plugin, beside
`dealerdirect/phpcodesniffer-composer-installer`, which still registers the Doctrine and Slevomat
standards it builds on. Delete the repository's `phpcs.xml.dist` and its `phpcs` and `phpcbf`
scripts, which the command replaces:

```json
"config": {
    "allow-plugins": {
        "bluenostrum/plugin-*": true,
        "dealerdirect/phpcodesniffer-composer-installer": true
    }
}
```

## The standard on its own

The standard is the `src/Bluenostrum/` directory of the package, its `ruleset.xml` and the sniffs.
The package registers no `installed_paths` entry for it, so PHP_CodeSniffer does not find it by
name: refer to it by path from your own `phpcs.xml.dist`, which resolves the path against its own
directory:

```xml
<?xml version="1.0"?>
<ruleset name="Project">
    <file>src</file>
    <rule ref="vendor/bluenostrum/plugin-phpcs/src/Bluenostrum"/>
</ruleset>
```

The whole standard brings the Doctrine Coding Standard and everything under
[What the standard enables](#what-the-standard-enables), the ceilings and their exclusions
included: no ceiling under `tests/`, `bin/` or `resources/`, no file length under `Entity/` and no
line length under `resources/migrations/`. For one sniff of the [Sniffs](#sniffs) alone, refer to
its file instead, and nothing else comes with it:

```xml
<rule ref="vendor/bluenostrum/plugin-phpcs/src/Bluenostrum/Sniffs/Enums/EnumCaseUppercaseSniff.php"/>
```

The Doctrine and Slevomat standards still come through
`dealerdirect/phpcodesniffer-composer-installer`, which stays allowed in `config.allow-plugins`.

The package is a Composer plugin. To use the standard without the command, deny the plugin in
`config.allow-plugins` (`"bluenostrum/plugin-phpcs": false`): Composer installs it without
loading it.
`bluenostrum/plugin-captainhook`'s `doctor` refuses a phpcs ruleset at the root, so use the
standard this way only in a project without that package.

## Usage

```bash
composer phpcs        # reports what the standard rejects
composer phpcs --fix  # fixes what phpcbf can
```

The command writes `var/phpcs.xml.dist` from `composer.json`, then runs PHP_CodeSniffer on it
from the root. The file is written on every run under `var/`, which the project keeps
out of git, so the root holds no tool file; point an editor integration at
`var/phpcs.xml.dist`. It holds:

- the `Bluenostrum` standard, referred to through this package's `ruleset.xml` by path;
- a `<file>` for every path the run checks: each `psr-4`, `psr-0`, `classmap` and `files` entry
  of the `composer.json` `autoload` and `autoload-dev` sections, and `bin/`, `config/` and
  `public/`, whichever exist, outside the vendor directory, as `bluenostrum/plugin-rector`
  analyses them;
- the repository's exclusions, below.

PHP_CodeSniffer resolves the paths and the standard's reference against the file's own directory,
so the file writes them one level up (`../src`). Nothing on the command line is the repository's,
so nothing narrows the run; a scoped `vendor/bin/phpcs --standard=var/phpcs.xml.dist src/Thing.php`
by hand still works on the written file.

## Settings

What a repository must leave out of the run goes under `extra.bluenostrum.phpcs.exclude` in
`composer.json`, one entry per reason:

```json
"extra": {
    "bluenostrum": {
        "phpcs": {
            "exclude": [
                {
                    "paths": ["tests/Fixture"],
                    "reason": "The fixtures violate the standard on purpose."
                },
                {
                    "sniffs": ["Bluenostrum.Enums.EnumValueSnakeCase"],
                    "paths": ["src/Http/Routing/HttpMethod.php"],
                    "reason": "HTTP method tokens are defined by RFC 7231."
                }
            ]
        }
    }
}
```

| Field | Holds |
|---|---|
| `paths` | Paths or patterns, relative to the root, left out of the run; a pattern matches as an `<exclude-pattern>` does |
| `sniffs` | The sniff codes left out on those paths, as `Standard.Category.Sniff`; left out, every sniff is |
| `reason` | Why PHP_CodeSniffer cannot check the code there |

An entry without `sniffs` becomes an `<exclude-pattern>` of the ruleset; one with `sniffs` becomes
an `<exclude-pattern>` under each sniff. The command refuses, with every problem at once, settings
that would weaken the standard, and runs nothing:

- An exclusion without `reason`, or without `paths`.
- A path that is absolute, climbs out with `..`, does not exist, lies in no path the run checks,
  or covers one whole (`src`, `tests/*`); a pattern starts inside a directory of a checked path
  (`tests/Fixture/*`, not `tests/*` or `*Fixture*`).
- A code that is no sniff: a standard or category (`Generic.Files`), or a message
  (`Generic.Files.LineLength.TooLong`).
- A field or setting it does not know.

### Paths no tool checks

A path that holds no code to check, such as fixtures, generated files or a test project, goes
once under `extra.bluenostrum.exclude`, which every bluenostrum tool plugin reads, instead of once
per tool:

```json
"extra": {
    "bluenostrum": {
        "exclude": [
            {
                "paths": ["tests/Fixture", "resources/generated/*.php"],
                "reason": "Fixtures and generated code hold nothing to check."
            }
        ]
    }
}
```

Each exclusion holds `paths`, relative to the root, and the `reason` they hold no code to check.
Only `*` is a wildcard, matching any characters within one path segment, never across `/`; a `?`
or `[` stands for itself. A directory excludes what lies below it, never a sibling sharing its
name: `tests/Fixture` leaves `tests/FixtureTest.php` and `tests/Fixtures/` alone.

Every file or directory a path matches becomes an `<exclude-pattern>` of the ruleset, after the
exclusions of `extra.bluenostrum.phpcs`. Unlike those, which PHP_CodeSniffer matches as patterns
anywhere in a path, a shared one is anchored at the root and ends at a `/` or the path's end,
case-sensitively, so `tests/Fixture` also leaves `src/tests/Fixture` checked. The pattern holds
the root's absolute path, which `var/` keeps out of git.

The command refuses, after the problems of the other settings:

- An `exclude` that is no list, an exclusion that is no object of `paths` and `reason`, one
  without either or with a field it does not know, and a path or reason that is blank.
- A path that is absolute or climbs out with `..`, is the whole project (`.`), or matches nothing.
- A path that covers a layout directory, `bin`, `public`, `src` or `tests`, one problem each:
  one that is the directory, or matches every file and directory directly inside it, dotfiles
  included (`src/*`, or `src/*.php` when `src` holds PHP files only).

## What the standard enables

| Rule | Value |
|---|---|
| `Doctrine` | The whole Doctrine Coding Standard, as the base |
| The bluenostrum sniffs | The table below |
| `SlevomatCodingStandard.Strings.DisallowVariableParsing` | No string interpolation in any syntax; use `sprintf()` |
| `SlevomatCodingStandard.PHP.ForbiddenClasses` | `DateTime` forbidden in favour of `DateTimeImmutable` |
| `SlevomatCodingStandard.TypeHints.DNFTypeHintFormat`, `Generic.WhiteSpace.LanguageConstructSpacing` | Enabled |
| `Generic.Files.LineEndings` | `\n` |
| `Generic.Files.LineLength` | Not applied under `resources/migrations/`, whose `addSql()` calls hold the DDL `migrations:diff` emits |
| `Generic.Metrics.CyclomaticComplexity`, `SlevomatCodingStandard.Complexity.Cognitive` | 12 |
| `Generic.Metrics.NestingLevel` | 4 |
| `SlevomatCodingStandard.Functions.FunctionLength` | 60 lines, comments excluded |
| `SlevomatCodingStandard.Files.FileLength` | 450 lines, comments excluded; not applied under `Entity/`, whose mapping attributes make a file long without making it complex |

The complexity and size ceilings apply to production code only: `tests/`, `bin/` and `resources/`
are excluded.

## Sniffs

| Sniff | Requires | Fixes |
|---|---|---|
| `Bluenostrum.Attributes.RequireMultiLineArguments` | An attribute with two or more arguments has one argument per line, the parentheses on lines of their own; an attribute with one argument may stay inline. A nested call, array, closure or arrow function is one argument | Yes, except an argument list holding comments |
| `Bluenostrum.Classes.AttributeOrder` | Attribute groups on a declaration, and the attributes inside one group, sorted by name | Yes |
| `Bluenostrum.Classes.MethodOrder` | In a class or enum, the constructor first, then every other method alphabetically | Yes |
| `Bluenostrum.Enums.EnumCaseOrder` | Enum cases sorted by name, case-insensitively, each keeping its docblock and attributes | Yes |
| `Bluenostrum.Enums.EnumCaseSpacing` | Exactly one blank line between consecutive cases, before a case's docblock or attributes | Yes, when the gap is whitespace only |
| `Bluenostrum.Enums.EnumCaseUppercase` | Every case named in `UPPER_CASE` | No: renaming a case would break its references |
| `Bluenostrum.Enums.EnumValueSnakeCase` | Every value of a string-backed enum in `snake_case` | No: rewriting a value would change the data persisted for it |
| `Bluenostrum.Formatting.StatementSpacing` | A blank line after a statement that assigns to a variable (`$x = …`, `$this->x = …`, `$x['key'] .= …`) or calls a method (`$object->call()`, `$object?->call()`, `self::call()`, `Name::call()`, a chain of calls being one statement) before the next statement, so no two assignments are adjacent and `Generic.Formatting.MultipleStatementAlignment` leaves each `=` one space. A comment on the statement's line stays with it; the last statement of a block needs none before `}`. Function calls, statements in a `for`, `while` or `if` condition, and property and constant declarations are left alone | Yes |
| `Bluenostrum.Webmozart.Assert` | Every `Webmozart\Assert\Assert` call written one argument per line with a trailing comma, and followed by a blank line unless it closes its block | Yes |

## With plugin-captainhook

`extra.bluenostrum.plugin` in this package's `composer.json` declares the `phpcs` command and the
`phpcs` settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs the command and whose
`doctor` refuses a `phpcs.xml.dist` at the root of a repository that installs the package.
