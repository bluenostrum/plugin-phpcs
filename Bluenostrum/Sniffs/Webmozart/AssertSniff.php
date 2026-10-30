<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Webmozart;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;
use Webmozart\Assert\Assert;

use function assert;
use function count;
use function in_array;
use function is_int;
use function is_string;
use function ltrim;
use function rtrim;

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

    /** @param array<int, array<string, mixed>> $tokens */
    private function checkBlankLineAfter(File $phpcsFile, array $tokens, int $parenClose): void
    {
        $semicolon = $phpcsFile->findNext(T_SEMICOLON, $parenClose + 1);

        if ($semicolon === false) {
            return;
        }

        $next = $phpcsFile->findNext(Tokens::EMPTY_TOKENS, $semicolon + 1, null, true);

        if ($next === false || $this->codeOf($tokens, $next) === T_CLOSE_CURLY_BRACKET) {
            return;
        }

        $lineGap = $this->lineOf($tokens, $next) - $this->lineOf($tokens, $semicolon);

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

    /** @param array<int, array<string, mixed>> $tokens */
    private function checkMultiLine(
        File $phpcsFile,
        array $tokens,
        int $classStart,
        int $parenOpen,
        int $parenClose,
    ): void {
        $args = $this->collectArguments($tokens, $parenOpen, $parenClose);

        if ($args === []) {
            return;
        }

        if ($this->isMultiLine($tokens, $args, $parenOpen, $parenClose)) {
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
        $inner  = $indent . self::INDENT_STEP;
        $eol    = $phpcsFile->eolChar;

        $newContent = '(';

        foreach ($args as [$argStart, $argEnd]) {
            $newContent .= $eol . $inner . $this->getTokenContent($tokens, $argStart, $argEnd) . ',';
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

    /** @param array<int, array<string, mixed>> $tokens */
    private function codeOf(array $tokens, int $ptr): int|string
    {
        $code = $tokens[$ptr]['code'];
        assert(is_int($code) || is_string($code));

        return $code;
    }

    /**
     * Splits the call's top-level arguments into [start, end] token ranges.
     *
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<ArgInfo>
     */
    private function collectArguments(array $tokens, int $parenOpen, int $parenClose): array
    {
        $args     = [];
        $argStart = null;
        $argEnd   = null;

        for ($i = $parenOpen + 1; $i < $parenClose; ++$i) {
            $code = $this->codeOf($tokens, $i);

            if ($code === T_WHITESPACE) {
                continue;
            }

            if ($code === T_COMMA) {
                if ($argStart !== null && $argEnd !== null) {
                    $args[] = [$argStart, $argEnd];
                }

                $argStart = null;
                $argEnd   = null;

                continue;
            }

            // Jump over any nested bracket so its commas don't split arguments.
            $closer = $this->matchingCloser($tokens, $i);

            $argStart ??= $i;
            $argEnd     = $closer ?? $i;
            $i          = $closer ?? $i;
        }

        if ($argStart !== null && $argEnd !== null) {
            $args[] = [$argStart, $argEnd];
        }

        return $args;
    }

    /**
     * Finds the local alias under which Webmozart\Assert\Assert is imported.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function findAssertAlias(File $phpcsFile, array $tokens): string|null
    {
        $usePtr = $phpcsFile->findNext(T_USE, 0);

        while ($usePtr !== false) {
            $name      = null;
            $alias     = null;
            $sawAs     = false;
            $ptr       = $usePtr + 1;
            $semicolon = $phpcsFile->findNext(T_SEMICOLON, $ptr);

            if ($semicolon === false) {
                break;
            }

            for ($i = $ptr; $i < $semicolon; ++$i) {
                $code = $this->codeOf($tokens, $i);

                if ($code === T_AS) {
                    $sawAs = true;

                    continue;
                }

                if (! $this->isNameToken($code)) {
                    continue;
                }

                $content = $tokens[$i]['content'];
                assert(is_string($content));

                if ($sawAs) {
                    $alias = $content;

                    continue;
                }

                $name ??= $content;
            }

            if ($name !== null && ltrim($name, '\\') === self::ASSERT_FQN) {
                return $alias ?? 'Assert';
            }

            $usePtr = $phpcsFile->findNext(T_USE, $semicolon + 1);
        }

        return null;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function getLineIndent(array $tokens, int $stackPtr): string
    {
        $line  = $this->lineOf($tokens, $stackPtr);
        $first = $stackPtr;

        while ($first > 0 && $this->lineOf($tokens, $first - 1) === $line) {
            --$first;
        }

        if ($this->codeOf($tokens, $first) !== T_WHITESPACE) {
            return '';
        }

        $content = $tokens[$first]['content'];
        assert(is_string($content));

        return rtrim($content, "\r\n");
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function getTokenContent(array $tokens, int $start, int $end): string
    {
        $content = '';

        for ($i = $start; $i <= $end; ++$i) {
            $tokenContent = $tokens[$i]['content'];
            assert(is_string($tokenContent));

            $content .= $tokenContent;
        }

        return $content;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param list<ArgInfo>                    $args
     */
    private function isMultiLine(array $tokens, array $args, int $parenOpen, int $parenClose): bool
    {
        assert($args !== []);

        $firstStart = $args[0][0];
        $lastEnd    = $args[count($args) - 1][1];

        // Opening paren must be followed by a line break before the first argument.
        if ($this->lineOf($tokens, $firstStart) === $this->lineOf($tokens, $parenOpen)) {
            return false;
        }

        // Each argument must start on a line after the previous one ended.
        for ($i = 1, $count = count($args); $i < $count; ++$i) {
            if ($this->lineOf($tokens, $args[$i][0]) <= $this->lineOf($tokens, $args[$i - 1][1])) {
                return false;
            }
        }

        // Closing paren must sit on its own line.
        if ($this->lineOf($tokens, $parenClose) <= $this->lineOf($tokens, $lastEnd)) {
            return false;
        }

        // A trailing comma must follow the last argument.
        for ($i = $lastEnd + 1; $i < $parenClose; ++$i) {
            $code = $this->codeOf($tokens, $i);

            if ($code === T_WHITESPACE) {
                continue;
            }

            return $code === T_COMMA;
        }

        return false;
    }

    private function isNameToken(int|string $code): bool
    {
        return in_array($code, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true);
    }

    private function isStatementStart(File $phpcsFile, int $classStart): bool
    {
        $prev = $phpcsFile->findPrevious(Tokens::EMPTY_TOKENS, $classStart - 1, null, true);

        if ($prev === false) {
            return true;
        }

        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        return match ($this->codeOf($tokens, $prev)) {
            T_SEMICOLON,
            T_OPEN_CURLY_BRACKET,
            T_CLOSE_CURLY_BRACKET,
            T_COLON,
            T_OPEN_TAG => true,
            default => false,
        };
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function isWebmozartAssert(File $phpcsFile, array $tokens, string $calledName): bool
    {
        $normalized = ltrim($calledName, '\\');

        if ($normalized === self::ASSERT_FQN) {
            return true;
        }

        $alias = $this->findAssertAlias($phpcsFile, $tokens);

        return $alias !== null && $normalized === $alias;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function lineOf(array $tokens, int $ptr): int
    {
        $line = $tokens[$ptr]['line'];
        assert(is_int($line));

        return $line;
    }

    /**
     * Returns the matching closer of a nested bracket, or null for any other
     * token.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function matchingCloser(array $tokens, int $ptr): int|null
    {
        $closer = $tokens[$ptr]['parenthesis_closer']
            ?? $tokens[$ptr]['bracket_closer']
            ?? $tokens[$ptr]['scope_closer']
            ?? null;
        assert($closer === null || is_int($closer));

        return $closer;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): int
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        $classPtr = $phpcsFile->findPrevious(T_WHITESPACE, $stackPtr - 1, null, true);

        if ($classPtr === false || ! $this->isNameToken($this->codeOf($tokens, $classPtr))) {
            return $stackPtr + 1;
        }

        $classStart = $classPtr;
        $calledName = $tokens[$classPtr]['content'];
        assert(is_string($calledName));

        if (! $this->isWebmozartAssert($phpcsFile, $tokens, $calledName)) {
            return $stackPtr + 1;
        }

        // Only handle Assert calls that are standalone statements.
        if (! $this->isStatementStart($phpcsFile, $classStart)) {
            return $stackPtr + 1;
        }

        $methodPtr = $phpcsFile->findNext(T_WHITESPACE, $stackPtr + 1, null, true);

        if ($methodPtr === false || $tokens[$methodPtr]['code'] !== T_STRING) {
            return $stackPtr + 1;
        }

        $parenOpen = $phpcsFile->findNext(T_WHITESPACE, $methodPtr + 1, null, true);

        if (
            $parenOpen === false
            || $tokens[$parenOpen]['code'] !== T_OPEN_PARENTHESIS
            || ($tokens[$parenOpen]['parenthesis_closer'] ?? null) === null
        ) {
            return $stackPtr + 1;
        }

        $parenClose = $tokens[$parenOpen]['parenthesis_closer'];
        assert(is_int($parenClose));

        $this->checkMultiLine($phpcsFile, $tokens, $classStart, $parenOpen, $parenClose);
        $this->checkBlankLineAfter($phpcsFile, $tokens, $parenClose);

        return $stackPtr + 1;
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_DOUBLE_COLON];
    }
}
