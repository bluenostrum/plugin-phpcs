<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Formatting;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

use function array_key_exists;
use function in_array;
use function sprintf;

use const T_CLOSE_CURLY_BRACKET;
use const T_CLOSE_PARENTHESIS;
use const T_CLOSE_TAG;
use const T_COMMENT;
use const T_DOUBLE_ARROW;
use const T_DOUBLE_COLON;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
use const T_NULLSAFE_OBJECT_OPERATOR;
use const T_OBJECT_OPERATOR;
use const T_OPEN_PARENTHESIS;
use const T_PARENT;
use const T_SELF;
use const T_SEMICOLON;
use const T_STATIC;
use const T_STRING;
use const T_VARIABLE;
use const T_WHITESPACE;

/**
 * Requires a blank line after a statement that assigns to a variable or calls a method, before the
 * next statement.
 *
 * With no two assignments on consecutive lines, Generic.Formatting.MultipleStatementAlignment has
 * nothing to align them with, so each assignment operator keeps a single space:
 * `$directory = getcwd();`, a blank line, then `$root = realpath($directory);`. Method calls stand
 * apart the same way: `$object->methodCall();`, a blank line, then `$object->anotherMethodCall();`.
 *
 * An assignment statement starts with a variable, `$x`, `$this->x` or `$x['key']`, and assigns at
 * its own level, outside parentheses. A method call statement starts with a variable or a class,
 * `$object->call()`, `$object?->call()`, `self::call()` or `Name::call()`, and ends in the call's
 * parentheses; methods chained in one statement, on one line or several, are one statement. A
 * comment after the statement on its line stays with it, and the last statement of a block needs
 * no blank line before the closing brace. Statements in a `for`, `while` or `if` condition,
 * function calls, and property and constant declarations are left alone.
 */
final class StatementSpacingSniff implements Sniff
{
    public const string CODE_BLANK_LINE_AFTER = 'BlankLineAfter';

    /** The tokens a method call statement starts with, besides a variable: a class. */
    private const array CLASS_TOKENS = [
        T_STRING,
        T_SELF,
        T_STATIC,
        T_PARENT,
        T_NAME_QUALIFIED,
        T_NAME_FULLY_QUALIFIED,
        T_NAME_RELATIVE,
    ];

    /** The first token after $ptr that is no whitespace, within a statement that has one. */
    private function after(TokenStack $tokens, int $ptr): int
    {
        do {
            ++$ptr;
        } while ($tokens->code($ptr) === T_WHITESPACE);

        return $ptr;
    }

    /**
     * True when a token of the statement after $start and before $end assigns at the statement's
     * level, outside the parentheses of the statement, which hold a call's arguments.
     */
    private function assigns(TokenStack $tokens, int $start, int $end): bool
    {
        $ptr = $start;

        while (++$ptr !== $end) {
            if ($tokens->code($ptr) === T_OPEN_PARENTHESIS) {
                $ptr = $tokens->pointer($ptr, 'parenthesis_closer');

                continue;
            }

            if (
                array_key_exists($tokens->code($ptr), Tokens::ASSIGNMENT_TOKENS)
                && $tokens->code($ptr) !== T_DOUBLE_ARROW
                && $tokens->level($ptr) === $tokens->level($start)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when the statement from $start to $end calls a method: an object or class operator
     * right after its first token, and the call's closing parenthesis right before its semicolon.
     */
    private function callsMethod(TokenStack $tokens, int $start, int $end): bool
    {
        $operators = $tokens->code($start) === T_VARIABLE
            ? [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]
            : [T_DOUBLE_COLON];

        return in_array($tokens->code($this->after($tokens, $start)), $operators, true)
            && $tokens->code($this->previous($tokens, $end)) === T_CLOSE_PARENTHESIS;
    }

    /**
     * What the statement the token starts is, "An assignment" or "A method call", or null when it
     * is neither, lies in a control structure's parentheses, or the token does not start it.
     */
    private function kind(File $phpcsFile, TokenStack $tokens, int $start): string|null
    {
        $parenthesis = $tokens->parenthesis($start);

        if ($parenthesis !== null && $tokens->findPointer($parenthesis, 'parenthesis_owner') !== null) {
            return null;
        }

        if ($phpcsFile->findStartOfStatement($start) !== $start) {
            return null;
        }

        $end = $phpcsFile->findEndOfStatement($start);

        if ($tokens->code($end) !== T_SEMICOLON) {
            return null;
        }

        if ($tokens->code($start) === T_VARIABLE && $this->assigns($tokens, $start, $end)) {
            return 'An assignment';
        }

        return $this->callsMethod($tokens, $start, $end) ? 'A method call' : null;
    }

    /** The next token after $ptr that is no whitespace. */
    private function next(TokenStack $tokens, int $ptr): int|null
    {
        do {
            ++$ptr;
        } while ($tokens->exists($ptr) && $tokens->code($ptr) === T_WHITESPACE);

        return $tokens->exists($ptr) ? $ptr : null;
    }

    /** The last token before $ptr that is no whitespace; the file's first token never is. */
    private function previous(TokenStack $tokens, int $ptr): int
    {
        do {
            --$ptr;
        } while ($tokens->code($ptr) === T_WHITESPACE);

        return $ptr;
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens = TokenStack::fromFile($phpcsFile);

        $kind = $this->kind($phpcsFile, $tokens, $stackPtr);

        if ($kind === null) {
            return;
        }

        $last = $phpcsFile->findEndOfStatement($stackPtr);

        $next = $this->next($tokens, $last);

        if ($next !== null && $tokens->code($next) === T_COMMENT && $tokens->line($next) === $tokens->line($last)) {
            $last = $next;

            $next = $this->next($tokens, $next);
        }

        if (
            $next === null
            || $tokens->code($next) === T_CLOSE_CURLY_BRACKET
            || $tokens->code($next) === T_CLOSE_TAG
            || $tokens->line($next) - $tokens->line($last) > 1
        ) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            sprintf('%s must be followed by a blank line before the next statement.', $kind),
            $stackPtr,
            self::CODE_BLANK_LINE_AFTER,
        );

        if (! $fix) {
            return;
        }

        $phpcsFile->fixer->addNewline($last);
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_VARIABLE, ...self::CLASS_TOKENS];
    }
}
