<?php

declare(strict_types=1);

namespace Bluenostrum\Configuration;

/**
 * One entry of extra.bluenostrum.phpcs.exclude, or of extra.bluenostrum.exclude with its paths
 * expanded, validated by Settings: paths left out of the run, for every sniff or for the sniffs
 * named.
 *
 * @internal Not part of the package's API; the phpcs command is.
 */
final readonly class Exclusion
{
    /**
     * @param list<string> $paths   relative to the root: as PHP_CodeSniffer matches them, or, when
     *                              literal, files and directories that exist under the root
     * @param list<string> $sniffs  none for every sniff
     * @param bool         $literal whether the paths name files and directories under the root,
     *                              each excluded with what lies under it and nothing else
     */
    public function __construct(
        public array $paths,
        public array $sniffs,
        public bool $literal,
    ) {
    }
}
