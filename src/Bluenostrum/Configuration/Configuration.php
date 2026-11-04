<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Standard;
use DOMDocument;
use DOMElement;
use RuntimeException;

use function array_map;
use function dirname;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function ord;
use function sprintf;
use function str_contains;
use function str_split;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * The phpcs.xml.dist a project runs PHP_CodeSniffer with, generated from its composer.json: the
 * Bluenostrum standard, referenced through this package's ruleset by path, the paths the run
 * checks, and the project's exclusions. Written under var/ on every run, so the root stays clean;
 * var/ is ignored by git in every bluenostrum repository. PHP_CodeSniffer resolves the checked
 * paths and the ruleset reference against the file's own directory, so they climb to the root
 * with "../".
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final readonly class Configuration
{
    public const string FILE = 'var/phpcs.xml.dist';

    /** The way from the file's directory to the root, where the checked paths are relative to. */
    private const string UP = '../';

    /** What an anchored exclude-pattern writes as it is: nothing a regular expression or PHP_CodeSniffer reads. */
    private const string LITERAL = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_/-';

    /**
     * An exclude-pattern matching the file or directory $path under $root and what lies under it,
     * nothing else: PHP_CodeSniffer matches the pattern as a case-insensitive regular expression,
     * "*" made ".*", anywhere in a file's absolute path, so the pattern turns case sensitivity
     * back on, starts at the root, ends at a separator or the path's end, and writes every
     * character but a letter, digit, "_", "-" or "/" as its byte's \xHH escape.
     */
    private static function anchored(string $root, string $path): string
    {
        $escaped = array_map(
            static fn (string $character): string => str_contains(self::LITERAL, $character)
                ? $character
                : sprintf('\x%02x', ord($character[0])),
            str_split($root . '/' . $path),
        );

        return sprintf('(?-i)^%s(?=/|$)', implode('', $escaped));
    }

    /** @param array<string, string> $attributes */
    private static function element(
        DOMDocument $document,
        string $name,
        array $attributes,
        string|null $text = null,
    ): DOMElement {
        $element = $document->createElement($name);

        if ($element === false) {
            throw new RuntimeException(sprintf('Could not create the <%s> element.', $name));
        }

        foreach ($attributes as $attribute => $value) {
            $element->setAttribute($attribute, $value);
        }

        if ($text !== null) {
            $element->appendChild($document->createTextNode($text));
        }

        return $element;
    }

    /**
     * An exclusion as PHP_CodeSniffer reads it: an exclude-pattern of the ruleset for every sniff,
     * anchored at $root when its paths are literal, or one under each sniff it names.
     */
    private static function exclude(
        DOMDocument $document,
        DOMElement $ruleset,
        Exclusion $exclusion,
        string $root,
    ): void {
        if ($exclusion->sniffs === []) {
            foreach ($exclusion->paths as $path) {
                $pattern = $exclusion->literal ? self::anchored($root, $path) : $path;

                $ruleset->appendChild(self::element($document, 'exclude-pattern', [], $pattern));
            }
        }

        foreach ($exclusion->sniffs as $sniff) {
            $rule = self::element($document, 'rule', ['ref' => $sniff]);

            foreach ($exclusion->paths as $path) {
                $rule->appendChild(self::element($document, 'exclude-pattern', [], $path));
            }

            $ruleset->appendChild($rule);
        }
    }

    /**
     * The configuration of the project as XML, applying the standard's ruleset.xml: this package's,
     * or the file given.
     *
     * @throws InvalidSettings
     */
    public static function for(Codebase $codebase, string|null $ruleset = null): string
    {
        $standard = self::ruleset($codebase, $ruleset ?? Standard::RULESET);

        $exclusions = Settings::of($codebase);

        $document = new DOMDocument('1.0');

        $document->formatOutput = true;

        $ruleset = self::element($document, 'ruleset', ['name' => 'project']);

        $document->appendChild($ruleset);

        $ruleset->appendChild(self::element($document, 'arg', ['value' => 'p']));

        $ruleset->appendChild(self::element($document, 'arg', ['name' => 'report', 'value' => 'full']));

        $ruleset->appendChild(self::element($document, 'rule', ['ref' => $standard]));

        foreach ($codebase->relativePaths() as $path) {
            $ruleset->appendChild(self::element($document, 'file', [], self::UP . $path));
        }

        foreach ($exclusions as $exclusion) {
            self::exclude($document, $ruleset, $exclusion, $codebase->project->root);
        }

        return (string) $document->saveXML();
    }

    /**
     * The path of the standard's ruleset.xml as the file refers to it: up from var/ and relative
     * to the root when the file lies under it, so the configuration holds nothing of the machine,
     * else absolute.
     */
    private static function ruleset(Codebase $codebase, string $ruleset): string
    {
        return str_starts_with($ruleset, $codebase->project->root . '/')
            ? self::UP . substr($ruleset, strlen($codebase->project->root) + 1)
            : $ruleset;
    }

    /**
     * Writes the configuration under the project's var/, creating it when missing, and returns
     * the file's path.
     *
     * @throws InvalidSettings
     */
    public static function write(Codebase $codebase): string
    {
        $xml = self::for($codebase);

        $file = $codebase->project->root . '/' . self::FILE;

        $directory = dirname($file);

        if (! is_dir($directory)) {
            mkdir($directory);
        }

        if (file_put_contents($file, $xml) === false) {
            throw new RuntimeException(sprintf('Could not write %s.', $file));
        }

        return $file;
    }
}
