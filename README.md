# bluenostrum/plugin-phpcs

The PHP_CodeSniffer standard every bluenostrum repository shares: the Doctrine Coding Standard,
the bluenostrum sniffs, and complexity and size ceilings for production code.

## Installation

The package is private; declare it as a VCS repository:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/bluenostrum/plugin-phpcs"
    }
]
```

```bash
composer require --dev bluenostrum/plugin-phpcs
```

The package is a `phpcodesniffer-standard`, which `dealerdirect/phpcodesniffer-composer-installer`
registers with PHP_CodeSniffer; allow the plugin in `config.allow-plugins`.

## Usage

A repository's `phpcs.xml.dist` references the `Bluenostrum` standard and lists its own files:

```xml
<?xml version="1.0"?>
<ruleset>
    <arg value="p"/>
    <arg name="report" value="full"/>

    <rule ref="Bluenostrum"/>

    <file>src</file>
    <file>tests</file>
</ruleset>
```

It adds only its files and the path excludes that are its own: the standard already exempts
`tests/`, `bin/` and `resources/` from the ceilings.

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
| `Bluenostrum.Attributes.RequireMultiLineArguments` | An attribute with two or more arguments has one argument per line, the parentheses on lines of their own; an attribute with one argument may stay inline | Yes, except an argument list holding comments |
| `Bluenostrum.Classes.AttributeOrder` | Attribute groups on a declaration, and the attributes inside one group, sorted by name | Yes |
| `Bluenostrum.Classes.MethodOrder` | In a class or enum, the constructor first, then every other method alphabetically | Yes |
| `Bluenostrum.Enums.EnumCaseOrder` | Enum cases sorted by name, case-insensitively, each keeping its docblock and attributes | Yes |
| `Bluenostrum.Enums.EnumCaseSpacing` | Exactly one blank line between consecutive cases, before a case's docblock or attributes | Yes, when the gap is whitespace only |
| `Bluenostrum.Enums.EnumCaseUppercase` | Every case named in `UPPER_CASE` | No: renaming a case would break its references |
| `Bluenostrum.Enums.EnumValueSnakeCase` | Every value of a string-backed enum in `snake_case` | No: rewriting a value would change the data persisted for it |
| `Bluenostrum.Webmozart.Assert` | Every `Webmozart\Assert\Assert` call written one argument per line with a trailing comma, and followed by a blank line unless it closes its block | Yes |
