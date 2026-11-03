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

## The configuration guard

The standard's `Bluenostrum.Configuration.ConfigurationGuard` sniff stops PHP_CodeSniffer, before
it checks a file, when the configuration a project gives it is weaker than the `Bluenostrum`
standard alone, and exits with PHP_CodeSniffer's process error, 16:

```text
ERROR: The PHP_CodeSniffer configuration is weaker than bluenostrum/plugin-phpcs's:
 - The configuration switches Generic.Files.LineLength off for all of tests: exclude it only for the files that need it.
```

It runs when PHP_CodeSniffer registers it, once every ruleset is read, so an exclude pattern or a
severity cannot keep it from running, and a configuration that would check no file stops too. It
rebuilds the standards the run reads, the project's `phpcs.xml.dist` among them, without the
command line, and compares them with the standard alone, both built in the same process:

- every sniff of the standard runs, with the properties the standard gives it; no code of the
  standard gets a lower severity; more sniffs are fine;
- no `<arg>` hides findings (`severity`, `error-severity`, `warning-severity`, `n`), narrows the
  sniffs (`sniffs`, `exclude`) or the files (`filter`, `l`, `extensions`), and no
  `ignore_errors_on_exit`, `ignore_warnings_on_exit` or `ignore_non_auto_fixable_on_exit` keeps
  findings from failing the run;
- a `<file>` entry covers every project path holding a file to check: each `psr-4`, `psr-0`,
  `classmap` and `files` entry of the `composer.json` `autoload` and `autoload-dev` sections, and
  `bin/`, `config/` and `public/`, outside the vendor directory, as `bluenostrum/plugin-rector`
  analyses them;
- no exclusion, alone or with others, leaves every file of a project path out, or a sniff or
  message of the standard out of all of one, beyond what the standard leaves out itself. Exclude
  each only for the files or directories that need it.

Exclusions are judged on the files of each path, the way PHP_CodeSniffer applies them: the files
its own `Filter` lets through, then each sniff's and each message's patterns, matched as
`File::process()` and `File::addMessage()` match them. A path with no file to check has nothing to
judge.

What the command line adds, its options and paths, belongs to the run: a scoped
`vendor/bin/phpcs src/Thing.php` or `--sniffs` passes, and plugin-captainhook's `doctor` refuses
them in the scripts and pipelines. Leaving the guard out of the run, with `<exclude name>` or
`<arg name="sniffs">`, removes it; `doctor` refuses that too. The guard adds about 0.2 s to a run.

## What the standard enables

| Rule | Value |
|---|---|
| `Doctrine` | The whole Doctrine Coding Standard, as the base |
| The bluenostrum sniffs | The table below |
| `SlevomatCodingStandard.Strings.DisallowVariableParsing` | No string interpolation in any syntax; use `sprintf()` |
| `SlevomatCodingStandard.PHP.ForbiddenClasses` | `DateTime` forbidden in favour of `DateTimeImmutable` |
| `SlevomatCodingStandard.TypeHints.DNFTypeHintFormat`, `Generic.WhiteSpace.LanguageConstructSpacing` | Enabled |
| `Generic.Formatting.MultipleStatementAlignment` | `maxPadding` 2: consecutive assignments align with 2 spaces at most, and one that would need more starts a new group, after the blank line `Bluenostrum.Formatting.AssignmentAlignment` requires |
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
| `Bluenostrum.Configuration.ConfigurationGuard` | A configuration no weaker than the standard: see [The configuration guard](#the-configuration-guard) | No: it stops the run |
| `Bluenostrum.Enums.EnumCaseOrder` | Enum cases sorted by name, case-insensitively, each keeping its docblock and attributes | Yes |
| `Bluenostrum.Enums.EnumCaseSpacing` | Exactly one blank line between consecutive cases, before a case's docblock or attributes | Yes, when the gap is whitespace only |
| `Bluenostrum.Enums.EnumCaseUppercase` | Every case named in `UPPER_CASE` | No: renaming a case would break its references |
| `Bluenostrum.Enums.EnumValueSnakeCase` | Every value of a string-backed enum in `snake_case` | No: rewriting a value would change the data persisted for it |
| `Bluenostrum.Formatting.AssignmentAlignment` | A blank line before an assignment that the consecutive assignments above it could align only with more than 2 spaces before its operator: `$root      = …` under `$directory = …` becomes `$root = …` after a blank line. The run splits from its top, as `Generic.Formatting.MultipleStatementAlignment` splits it | Yes; the alignment sniff then gives the new group its single space |
| `Bluenostrum.Webmozart.Assert` | Every `Webmozart\Assert\Assert` call written one argument per line with a trailing comma, and followed by a blank line unless it closes its block | Yes |
