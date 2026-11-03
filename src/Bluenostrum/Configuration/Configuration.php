<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

use DOMDocument;
use DOMElement;
use RuntimeException;

use function file_put_contents;
use function realpath;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * The phpcs.xml.dist a project runs PHP_CodeSniffer with, generated from its composer.json: the
 * Bluenostrum standard, referenced through this package's ruleset by path, the paths the run
 * checks, and the project's exclusions. Written at the project root on every run and on every
 * install, so an editor finds it too; the project ignores it in git.
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final readonly class Configuration
{
    public const string FILE = 'phpcs.xml.dist';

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
     * or one under each sniff it names.
     */
    private static function exclude(DOMDocument $document, DOMElement $ruleset, Exclusion $exclusion): void
    {
        if ($exclusion->sniffs === []) {
            foreach ($exclusion->paths as $path) {
                $ruleset->appendChild(self::element($document, 'exclude-pattern', [], $path));
            }

            return;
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
     * The configuration of the project as XML.
     *
     * @throws InvalidSettings
     */
    public static function for(Project $project): string
    {
        $exclusions = Settings::of($project);

        $document = new DOMDocument('1.0');

        $document->formatOutput = true;

        $ruleset = self::element($document, 'ruleset', ['name' => 'project']);

        $document->appendChild($ruleset);

        $ruleset->appendChild(self::element($document, 'arg', ['value' => 'p']));

        $ruleset->appendChild(self::element($document, 'arg', ['name' => 'report', 'value' => 'full']));

        $ruleset->appendChild(self::element($document, 'rule', ['ref' => self::ruleset($project)]));

        foreach ($project->relativePaths() as $path) {
            $ruleset->appendChild(self::element($document, 'file', [], $path));
        }

        foreach ($exclusions as $exclusion) {
            self::exclude($document, $ruleset, $exclusion);
        }

        return (string) $document->saveXML();
    }

    /**
     * The path of this package's ruleset.xml as the project refers to it: relative to the root
     * when the package is installed under it, so the file holds nothing of the machine, else
     * absolute.
     */
    private static function ruleset(Project $project): string
    {
        $ruleset = (string) realpath(__DIR__ . '/../ruleset.xml');

        return str_starts_with($ruleset, $project->root . '/')
            ? substr($ruleset, strlen($project->root) + 1)
            : $ruleset;
    }

    /**
     * Writes the configuration at the project root, and returns its path.
     *
     * @throws InvalidSettings
     */
    public static function write(Project $project): string
    {
        $xml = self::for($project);

        $file = $project->root . '/' . self::FILE;

        if (file_put_contents($file, $xml) === false) {
            throw new RuntimeException(sprintf('Could not write %s.', $file));
        }

        return $file;
    }
}
