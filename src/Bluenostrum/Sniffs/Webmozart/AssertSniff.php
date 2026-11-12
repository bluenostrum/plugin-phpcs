<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Webmozart;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;
use Webmozart\Assert\Assert;

use function assert;
use function in_array;
use function is_int;
use function ltrim;

use const T_AS;
use const T_CLOSE_CURLY_BRACKET;
use const T_COLON;
use const T_COMMA;
use const T_DOUBLE_COLON;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
use const T_OPEN_CURLY_BRACKET;
use const T_OPEN_PARENTHESIS;
use const T_OPEN_SHORT_ARRAY;
use const T_OPEN_TAG;
use const T_SEMICOLON;
use const T_STRING;
use const T_USE;
use const T_WHITESPACE;

/**
 * Enforces formatting of Webmozart\Assert\Assert calls.
 *
 * Every static call on the imported (or fully qualified) Webmozart Assert
 * helper is required to be written in a multi-line style, with each argument
 * on its own line and a trailing comma after the last one, and to be followed
 * by a blank line (unless it is the last statement in a block, i.e. it is
 * immediately followed by a closing brace).
 *
 * This sniff includes an auto-fixer.
 *
 * @psalm-type ArgInfo = array{0: int, 1: int}
 * @phpstan-type ArgInfo = array{0: int, 1: int}
 */
final class AssertSniff implements Sniff
{
    public const string CODE_NOT_MULTI_LINE = 'NotMultiLine';

    public const string CODE_NO_BLANK_LINE_AFTER = 'NoBlankLineAfter';

    private const string ASSERT_FQN = Assert::class;

    private const string INDENT_STEP = '    ';

    private function checkBlankLineAfter(File $phpcsFile, TokenStack $tokens, int $parenClose): void
    {
        $semicolon = $phpcsFile->findNext(T_SEMICOLON, $parenClose);

        if ($semicolon === false) {
            return;
        }

        $next = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $semicolon + 1, null, true);

        if ($next === false || $tokens->code($next) === T_CLOSE_CURLY_BRACKET) {
            return;
        }

        $lineGap = $tokens->line($next) - $tokens->line($semicolon);

        if ($lineGap >= 2) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            'A Webmozart Assert call must be followed by a blank line.',
            $semicolon,
            self::CODE_NO_BLANK_LINE_AFTER,
        );

        if (! $fix) {
            return;
        }

        $phpcsFile->fixer->addNewline($semicolon);
    }

    private function checkMultiLine(
        File $phpcsFile,
        TokenStack $tokens,
        int $classStart,
        int $parenOpen,
        int $parenClose,
    ): void {
        $args = $this->collectArguments($tokens, $parenOpen, $parenClose);

        if ($args === []) {
            return;
        }

        if ($this->isMultiLine($phpcsFile, $tokens, $args, $parenOpen, $parenClose)) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            'Webmozart Assert call must be multi-line, with one argument per line.',
            $parenOpen,
            self::CODE_NOT_MULTI_LINE,
        );

        if (! $fix) {
            return;
        }

        $indent = $this->getLineIndent($tokens, $classStart);

        $inner = $indent . self::INDENT_STEP;

        $eol = $phpcsFile->eolChar;

        $newContent = '(';

        foreach ($args as [$argStart, $argEnd]) {
            $newContent .= $eol . $inner . $tokens->contentBetween($argStart, $argEnd) . ',';
        }

        $newContent .= $eol . $indent . ')';

        $fixer = $phpcsFile->fixer;

        $fixer->beginChangeset();

        $fixer->replaceToken($parenOpen, $newContent);

        for ($i = $parenOpen + 1; $i <= $parenClose; ++$i) {
            $fixer->replaceToken($i, '');
        }

        $fixer->endChangeset();
    }

    /**
     * Splits the call's top-level arguments into [start, end] token ranges.
     *
     * @return list<ArgInfo>
     */
    private function collectArguments(TokenStack $tokens, int $parenOpen, int $parenClose): array
    {
        $args = [];

        $current = null;

        for ($i = $parenOpen + 1; $i < $parenClose; ++$i) {
            $code = $tokens->code($i);

            if ($code === T_WHITESPACE) {
                continue;
            }

            if ($code === T_COMMA) {
                if ($current !== null) {
                    $args[] = $current;
                }

                $current = null;

                continue;
            }

            // Jump over any nested bracket so its commas don't split arguments.
            $end = $this->matchingCloser($tokens, $i) ?? $i;

            $current = [$current[0] ?? $i, $end];

            $i = $end;
        }

        if ($current !== null) {
            $args[] = $current;
        }

        return $args;
    }

    /**
     * Finds the local alias under which Webmozart\Assert\Assert is imported.
     */
    private function findAssertAlias(File $phpcsFile, TokenStack $tokens): string|null
    {
        $ptr = 0;

        while (($usePtr = $phpcsFile->findNext(T_USE, $ptr)) !== false) {
            $semicolon = $phpcsFile->findNext(T_SEMICOLON, $usePtr);

            if ($semicolon === false) {
                return null;
            }

            $alias = $this->importedAssertAlias($tokens, $usePtr, $semicolon);

            if ($alias !== null) {
                return $alias;
            }

            $ptr = $semicolon;
        }

        return null;
    }

    private function getLineIndent(TokenStack $tokens, int $stackPtr): string
    {
        $line = $tokens->line($stackPtr);

        $first = $stackPtr;

        while ($first > 0 && $tokens->line($first - 1) === $line) {
            --$first;
        }

        if ($tokens->code($first) !== T_WHITESPACE) {
            return '';
        }

        return $tokens->content($first);
    }

    /**
     * Returns the local name a use statement gives Webmozart\Assert\Assert, or
     * null when the statement imports something else.
     */
    private function importedAssertAlias(TokenStack $tokens, int $usePtr, int $semicolon): string|null
    {
        $name = null;

        $alias = null;

        $sawAs = false;

        for ($ptr = $usePtr; $ptr !== $semicolon; ++$ptr) {
            $code = $tokens->code($ptr);

            if ($code === T_AS) {
                $sawAs = true;

                continue;
            }

            if (! $this->isNameToken($code)) {
                continue;
            }

            $content = $tokens->content($ptr);

            if ($sawAs) {
                $alias = $content;
            }

            $name ??= $content;
        }

        if ($name === null || ltrim($name, '\\') !== self::ASSERT_FQN) {
            return null;
        }

        return $alias ?? 'Assert';
    }

    /** @param list<ArgInfo> $args */
    private function isMultiLine(
        File $phpcsFile,
        TokenStack $tokens,
        array $args,
        int $parenOpen,
        int $parenClose,
    ): bool {
        $previousEnd = $parenOpen;

        foreach ($args as [$argStart, $argEnd]) {
            if ($tokens->line($argStart) <= $tokens->line($previousEnd)) {
                return false;
            }

            $previousEnd = $argEnd;
        }

        // Closing paren must sit on its own line.
        if ($tokens->line($parenClose) <= $tokens->line($previousEnd)) {
            return false;
        }

        // A trailing comma must follow the last argument.
        $afterLast = $phpcsFile->findNext(T_WHITESPACE, $previousEnd + 1, null, true);

        assert(is_int($afterLast));

        return $tokens->code($afterLast) === T_COMMA;
    }

    private function isNameToken(int|string $code): bool
    {
        return in_array($code, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true);
    }

    private function isStatementStart(TokenStack $tokens, int $classStart): bool
    {
        return match ($tokens->code($this->previousExcept($tokens, $classStart - 1, Tokens::EMPTY_TOKENS))) {
            T_SEMICOLON,
            T_OPEN_CURLY_BRACKET,
            T_CLOSE_CURLY_BRACKET,
            T_COLON,
            T_OPEN_TAG => true,
            default => false,
        };
    }

    private function isWebmozartAssert(File $phpcsFile, TokenStack $tokens, string $calledName): bool
    {
        $normalized = ltrim($calledName, '\\');

        if ($normalized === self::ASSERT_FQN) {
            return true;
        }

        $alias = $this->findAssertAlias($phpcsFile, $tokens);

        return $alias !== null && $normalized === $alias;
    }

    /**
     * Returns the matching closer of a nested bracket, or null for any other
     * token.
     */
    private function matchingCloser(TokenStack $tokens, int $ptr): int|null
    {
        return match ($tokens->code($ptr)) {
            T_OPEN_PARENTHESIS => $tokens->findPointer($ptr, 'parenthesis_closer'),
            T_OPEN_SHORT_ARRAY,
            T_OPEN_CURLY_BRACKET => $tokens->findPointer($ptr, 'bracket_closer'),
            default => null,
        };
    }

    /**
     * Returns the closest token at or before the given one whose code is not among $skipped. The
     * first token of a file is its open tag or inline HTML, never skipped, so there always is one.
     *
     * @param array<int|string> $skipped
     */
    private function previousExcept(TokenStack $tokens, int $ptr, array $skipped): int
    {
        while (in_array($tokens->code($ptr), $skipped, true)) {
            --$ptr;
        }

        return $ptr;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens = TokenStack::fromFile($phpcsFile);

        $classStart = $this->previousExcept($tokens, $stackPtr - 1, [T_WHITESPACE]);

        $calledName = $tokens->content($classStart);

        if (! $this->isWebmozartAssert($phpcsFile, $tokens, $calledName)) {
            return;
        }

        // Only handle Assert calls that are standalone statements.
        if (! $this->isStatementStart($tokens, $classStart)) {
            return;
        }

        $methodPtr = $phpcsFile->findNext(T_WHITESPACE, $stackPtr + 1, null, true);

        if ($methodPtr === false || $tokens->code($methodPtr) !== T_STRING) {
            return;
        }

        $parenOpen = $phpcsFile->findNext(T_WHITESPACE, $methodPtr + 1, null, true);

        if ($parenOpen === false) {
            return;
        }

        $parenClose = $tokens->findPointer($parenOpen, 'parenthesis_closer');

        if ($parenClose === null) {
            return;
        }

        $this->checkMultiLine($phpcsFile, $tokens, $classStart, $parenOpen, $parenClose);

        $this->checkBlankLineAfter($phpcsFile, $tokens, $parenClose);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_DOUBLE_COLON];
    }
}
