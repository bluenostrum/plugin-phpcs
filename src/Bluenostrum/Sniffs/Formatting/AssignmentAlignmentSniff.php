<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Formatting;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

use function array_key_exists;
use function array_reverse;
use function max;
use function min;
use function sprintf;
use function strlen;

use const PHP_INT_MAX;
use const PHP_INT_MIN;
use const T_DOUBLE_ARROW;
use const T_SEMICOLON;

/**
 * Requires a blank line before an assignment that its group cannot align with 2 spaces or fewer.
 *
 * Generic.Formatting.MultipleStatementAlignment aligns the assignment operators of consecutive
 * statements, and the standard sets its maxPadding to 2, so it starts a new group, with a single
 * space, at the assignment whose alignment would take more. This sniff marks that start with a
 * blank line: `$root      = …` under `$directory = …` becomes `$root = …` after a blank line.
 *
 * It splits a run of consecutive assignment statements as the alignment sniff does: aligned at
 * the end of the operator, an assignment takes 1 space plus the columns its operator ends short
 * of the group's furthest, so a group stays within 2 spaces while its operators end at most one
 * column apart. An assignment inside parentheses, one after another in the same statement, and
 * statements on one line are not aligned, so they are left alone.
 */
final class AssignmentAlignmentSniff implements Sniff
{
    public const string CODE_BLANK_LINE_REQUIRED = 'BlankLineRequired';

    /** The most spaces the alignment sniff may put before an operator, as the standard sets it. */
    private const int MAX_PADDING = 2;

    /**
     * The last token before $ptr that is no whitespace or comment. The first token of a file is
     * its open tag or inline HTML, so there always is one.
     */
    private function before(TokenStack $tokens, int $ptr): int
    {
        do {
            --$ptr;
        } while (array_key_exists($tokens->code($ptr), Tokens::EMPTY_TOKENS));

        return $ptr;
    }

    /**
     * The column where the leading assignment operator of a statement ends, or null when the
     * token is not one: not inside parentheses, on the line its statement starts, and the first
     * assignment of the statement.
     */
    private function end(File $phpcsFile, TokenStack $tokens, int $assign): int|null
    {
        if ($tokens->has($assign, 'nested_parenthesis')) {
            return null;
        }

        $start = $phpcsFile->findStartOfStatement($assign);

        if ($tokens->line($start) !== $tokens->line($assign)) {
            return null;
        }

        if ($phpcsFile->findNext($this->operators(), $start) !== $assign) {
            return null;
        }

        return $tokens->column($this->before($tokens, $assign) + 1) + strlen($tokens->content($assign));
    }

    /** @return array<int|string, int|string> the assignment operators the alignment sniff aligns */
    private function operators(): array
    {
        $operators = Tokens::ASSIGNMENT_TOKENS;
        unset($operators[T_DOUBLE_ARROW]);

        return $operators;
    }

    /**
     * The start and the leading operator's end of the statement that ends on the line right above
     * the statement at $start, at the same level, or null when there is none.
     *
     * @return array{int, int}|null
     */
    private function previous(File $phpcsFile, TokenStack $tokens, int $start): array|null
    {
        $end = $this->before($tokens, $start);

        if (
            $tokens->code($end) !== T_SEMICOLON
            || $tokens->line($end) !== $tokens->line($start) - 1
            || $tokens->level($end) !== $tokens->level($start)
        ) {
            return null;
        }

        $previous = $phpcsFile->findStartOfStatement($this->before($tokens, $end));

        $assign = $phpcsFile->findNext($this->operators(), $previous, $end);
        $column = $assign === false ? null : $this->end($phpcsFile, $tokens, $assign);

        return $column === null ? null : [$previous, $column];
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens = TokenStack::fromFile($phpcsFile);

        $end = $this->end($phpcsFile, $tokens, $stackPtr);

        if ($end === null) {
            return;
        }

        $start = $phpcsFile->findStartOfStatement($stackPtr);

        $above = [];

        $previous = $this->previous($phpcsFile, $tokens, $start);

        while ($previous !== null) {
            $above[] = $previous[1];

            $previous = $this->previous($phpcsFile, $tokens, $previous[0]);
        }

        if (! $this->startsGroup(array_reverse($above), $end)) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            sprintf(
                'Aligning this assignment with those above it would take more than %d spaces before "%s":'
                . ' separate it with a blank line.',
                self::MAX_PADDING,
                $tokens->content($stackPtr),
            ),
            $stackPtr,
            self::CODE_BLANK_LINE_REQUIRED,
        );

        if (! $fix) {
            return;
        }

        $phpcsFile->fixer->addNewline($this->before($tokens, $start));
    }

    /** @return array<int|string, int|string> */
    #[Override]
    public function register(): array
    {
        return $this->operators();
    }

    /**
     * True when the operator end starts a group of its own after the ends of the statements above
     * it, top first: the run splits from its start wherever the ends would spread over more columns
     * than the padding allows, and the end would spread the last group so.
     *
     * @param list<int> $above
     */
    private function startsGroup(array $above, int $end): bool
    {
        $lowest  = PHP_INT_MAX;
        $highest = PHP_INT_MIN;

        foreach ($above as $prior) {
            $restarts = max($highest, $prior) - min($lowest, $prior) >= self::MAX_PADDING;

            $lowest  = $restarts ? $prior : min($lowest, $prior);
            $highest = $restarts ? $prior : max($highest, $prior);
        }

        return max($highest, $end) - min($lowest, $end) >= self::MAX_PADDING;
    }
}
