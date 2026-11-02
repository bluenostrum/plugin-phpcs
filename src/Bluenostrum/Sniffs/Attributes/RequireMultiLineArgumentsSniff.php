<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Attributes;

use Bluenostrum\Helpers\TokenStack;
use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

use function count;
use function explode;
use function implode;
use function in_array;
use function ltrim;
use function max;
use function sprintf;
use function str_repeat;
use function strlen;
use function substr;

use const T_ATTRIBUTE;
use const T_COMMA;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NS_SEPARATOR;
use const T_OPEN_PARENTHESIS;
use const T_STRING;
use const T_WHITESPACE;

/**
 * Requires attributes with two or more arguments to be written with one
 * argument per line.
 *
 * Expected layout:
 *
 *   #[ORM\Column(
 *       type: 'string',
 *       length: 255,
 *   )]
 *
 * The opening parenthesis ends its line, every argument starts on its own
 * line indented one level deeper than the attribute, and the closing
 * parenthesis starts its own line. Attributes with a single argument may
 * stay inline. The trailing comma itself is enforced by
 * SlevomatCodingStandard.Functions.RequireTrailingCommaInCall.
 *
 * This sniff includes an auto-fixer that rebuilds the argument list and
 * re-indents arguments spanning several lines. Argument lists containing
 * comments are reported but left untouched.
 *
 * @psalm-type ArgumentInfo = array{start: int, end: int}
 * @phpstan-type ArgumentInfo = array{start: int, end: int}
 * @psalm-type AttributeInfo = array{name: string, nameStart: int, opener: int, closer: int}
 * @phpstan-type AttributeInfo = array{name: string, nameStart: int, opener: int, closer: int}
 */
final class RequireMultiLineArgumentsSniff implements Sniff
{
    public const string CODE_MULTI_LINE_REQUIRED = 'MultiLineRequired';

    public const string CODE_ONE_ARGUMENT_PER_LINE = 'OneArgumentPerLine';

    private const int INDENT_SIZE = 4;

    /** @param AttributeInfo $attribute */
    private function checkAttribute(File $phpcsFile, TokenStack $tokens, array $attribute): void
    {
        $arguments = $this->collectArguments($tokens, $attribute['opener'], $attribute['closer']);

        if (count($arguments) < 2) {
            return;
        }

        if ($this->isCorrectlyFormatted($tokens, $attribute['opener'], $attribute['closer'], $arguments)) {
            return;
        }

        $isSingleLine = $tokens->line($attribute['opener']) === $tokens->line($attribute['closer']);

        $code = $isSingleLine ? self::CODE_MULTI_LINE_REQUIRED : self::CODE_ONE_ARGUMENT_PER_LINE;

        $message = sprintf(
            $isSingleLine
                ? 'Attribute %s has %d arguments and must be written with one argument per line.'
                : 'Attribute %s has %d arguments; each argument and the closing parenthesis '
                    . 'must start on its own line.',
            $attribute['name'],
            count($arguments),
        );

        if ($this->containsComment($phpcsFile, $attribute['opener'], $attribute['closer'])) {
            $phpcsFile->addError($message, $attribute['nameStart'], $code);

            return;
        }

        $fix = $phpcsFile->addFixableError($message, $attribute['nameStart'], $code);

        if (! $fix) {
            return;
        }

        $this->fixArguments($phpcsFile, $tokens, $attribute, $arguments);
    }

    /**
     * Collects the top-level arguments between an attribute's parentheses.
     *
     * Nested parentheses, arrays, closures and attribute groups are skipped
     * so that commas inside them do not split an argument.
     *
     * @return list<ArgumentInfo>
     */
    private function collectArguments(TokenStack $tokens, int $opener, int $closer): array
    {
        $arguments = [];
        $start     = null;
        $end       = $opener;
        $ptr       = $opener + 1;

        while ($ptr < $closer) {
            $code = $tokens->code($ptr);

            if ($code === T_COMMA) {
                if ($start !== null) {
                    $arguments[] = ['start' => $start, 'end' => $end];
                    $start       = null;
                }

                ++$ptr;

                continue;
            }

            if ((Tokens::EMPTY_TOKENS[$code] ?? null) !== null) {
                ++$ptr;

                continue;
            }

            $start ??= $ptr;
            $end     = $this->skipNested($tokens, $ptr);
            $ptr     = $end + 1;
        }

        if ($start !== null) {
            $arguments[] = ['start' => $start, 'end' => $end];
        }

        return $arguments;
    }

    /**
     * Collects every attribute inside a group that has an argument list.
     *
     * @return list<AttributeInfo>
     */
    private function collectAttributes(TokenStack $tokens, int $groupOpener, int $groupCloser): array
    {
        $attributes = [];
        $ptr        = $groupOpener + 1;

        while ($ptr !== $groupCloser) {
            if (! $this->isNameToken($tokens, $ptr)) {
                $ptr = $this->skipNested($tokens, $ptr) + 1;

                continue;
            }

            $nameStart = $ptr;
            $name      = $tokens->content($ptr);

            ++$ptr;

            while ($tokens->code($ptr) === T_WHITESPACE) {
                ++$ptr;
            }

            if ($tokens->code($ptr) !== T_OPEN_PARENTHESIS) {
                continue;
            }

            $closer = $tokens->pointer($ptr, 'parenthesis_closer');

            $attributes[] = [
                'name'      => $name,
                'nameStart' => $nameStart,
                'opener'    => $ptr,
                'closer'    => $closer,
            ];

            $ptr = $closer;
        }

        return $attributes;
    }

    private function containsComment(File $phpcsFile, int $opener, int $closer): bool
    {
        return $phpcsFile->findNext(Tokens::COMMENT_TOKENS, $opener, $closer) !== false;
    }

    /**
     * @param AttributeInfo      $attribute
     * @param list<ArgumentInfo> $arguments
     */
    private function fixArguments(File $phpcsFile, TokenStack $tokens, array $attribute, array $arguments): void
    {
        $baseIndent     = $this->getLineIndent($tokens, $attribute['nameStart']);
        $argumentIndent = $baseIndent + self::INDENT_SIZE;

        $content = "(\n";

        foreach ($arguments as $argument) {
            $raw   = $tokens->contentBetween($argument['start'], $argument['end']);
            $delta = $argumentIndent - $this->getLineIndent($tokens, $argument['start']);

            $content .= str_repeat(' ', $argumentIndent) . $this->reindent($raw, $delta) . ",\n";
        }

        $content .= str_repeat(' ', $baseIndent) . ')';

        $fixer = $phpcsFile->fixer;

        $fixer->beginChangeset();

        $fixer->replaceToken($attribute['opener'], $content);

        for ($ptr = $attribute['opener'] + 1; $ptr <= $attribute['closer']; ++$ptr) {
            $fixer->replaceToken($ptr, '');
        }

        $fixer->endChangeset();
    }

    /**
     * Returns the indentation width of the line containing the given token.
     */
    private function getLineIndent(TokenStack $tokens, int $ptr): int
    {
        $line  = $tokens->line($ptr);
        $first = $ptr;

        while ($first > 0 && $tokens->line($first - 1) === $line) {
            --$first;
        }

        if ($tokens->code($first) === T_WHITESPACE) {
            ++$first;
        }

        return $tokens->column($first) - 1;
    }

    /** @param list<ArgumentInfo> $arguments */
    private function isCorrectlyFormatted(TokenStack $tokens, int $opener, int $closer, array $arguments): bool
    {
        $previousEndLine = $tokens->line($opener);

        foreach ($arguments as $argument) {
            if ($tokens->line($argument['start']) <= $previousEndLine) {
                return false;
            }

            $previousEndLine = $tokens->line($argument['end']);
        }

        return $tokens->line($closer) > $previousEndLine;
    }

    private function isNameToken(TokenStack $tokens, int $ptr): bool
    {
        return in_array(
            $tokens->code($ptr),
            [T_STRING, T_NS_SEPARATOR, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED],
            true,
        );
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        $tokens      = TokenStack::fromFile($phpcsFile);
        $groupCloser = $tokens->pointer($stackPtr, 'attribute_closer');

        foreach ($this->collectAttributes($tokens, $stackPtr, $groupCloser) as $attribute) {
            $this->checkAttribute($phpcsFile, $tokens, $attribute);
        }
    }

    /** @return list<int|string> */
    #[Override]
    public function register(): array
    {
        return [T_ATTRIBUTE];
    }

    /**
     * Shifts the indentation of every line after the first by the given delta.
     */
    private function reindent(string $content, int $delta): string
    {
        $lines = explode("\n", $content);

        foreach ($lines as $index => $line) {
            if ($index === 0 || $line === '') {
                continue;
            }

            $leading       = strlen($line) - strlen(ltrim($line, ' '));
            $lines[$index] = str_repeat(' ', max(0, $leading + $delta)) . substr($line, $leading);
        }

        return implode("\n", $lines);
    }

    /**
     * Returns the closer of the nested structure opened at the given token,
     * or the token itself when it opens nothing.
     */
    private function skipNested(TokenStack $tokens, int $ptr): int
    {
        $code = $tokens->code($ptr);

        if ($code === T_OPEN_PARENTHESIS) {
            return $tokens->pointer($ptr, 'parenthesis_closer');
        }

        if ($code === T_ATTRIBUTE) {
            return $tokens->pointer($ptr, 'attribute_closer');
        }

        if ($tokens->findPointer($ptr, 'bracket_opener') === $ptr) {
            return $tokens->pointer($ptr, 'bracket_closer');
        }

        if ($tokens->findPointer($ptr, 'scope_opener') === $ptr) {
            return $tokens->pointer($ptr, 'scope_closer');
        }

        return $ptr;
    }
}
