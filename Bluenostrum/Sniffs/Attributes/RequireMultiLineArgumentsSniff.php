<?php

declare(strict_types=1);

namespace Bluenostrum\Sniffs\Attributes;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

use function assert;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_int;
use function is_string;
use function ltrim;
use function min;
use function sprintf;
use function str_contains;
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

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param AttributeInfo                    $attribute
     */
    private function checkAttribute(File $phpcsFile, array $tokens, array $attribute): void
    {
        $arguments = $this->collectArguments($tokens, $attribute['opener'], $attribute['closer']);

        if (count($arguments) < 2) {
            return;
        }

        if ($this->isCorrectlyFormatted($tokens, $attribute['opener'], $attribute['closer'], $arguments)) {
            return;
        }

        $isSingleLine = $tokens[$attribute['opener']]['line'] === $tokens[$attribute['closer']]['line'];

        $code = $isSingleLine ? self::CODE_MULTI_LINE_REQUIRED : self::CODE_ONE_ARGUMENT_PER_LINE;

        $message = sprintf(
            $isSingleLine
                ? 'Attribute %s has %d arguments and must be written with one argument per line.'
                : 'Attribute %s has %d arguments; each argument and the closing parenthesis '
                    . 'must start on its own line.',
            $attribute['name'],
            count($arguments),
        );

        if ($this->containsComment($tokens, $attribute['opener'], $attribute['closer'])) {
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
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<ArgumentInfo>
     */
    private function collectArguments(array $tokens, int $opener, int $closer): array
    {
        $arguments = [];
        $start     = null;
        $end       = $opener;
        $ptr       = $opener + 1;

        while ($ptr < $closer) {
            $code = $tokens[$ptr]['code'];
            assert(is_int($code) || is_string($code));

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
     * @param array<int, array<string, mixed>> $tokens
     *
     * @return list<AttributeInfo>
     */
    private function collectAttributes(array $tokens, int $groupOpener, int $groupCloser): array
    {
        $attributes = [];
        $ptr        = $groupOpener + 1;

        while ($ptr < $groupCloser) {
            $code = $tokens[$ptr]['code'];
            assert(is_int($code) || is_string($code));

            if ($code === T_COMMA || (Tokens::EMPTY_TOKENS[$code] ?? null) !== null) {
                ++$ptr;

                continue;
            }

            $nameStart = $ptr;
            $name      = '';

            while ($ptr < $groupCloser && $this->isNameToken($tokens, $ptr)) {
                $content = $tokens[$ptr]['content'];
                assert(is_string($content));

                $name .= $content;
                ++$ptr;
            }

            if ($name === '') {
                $ptr = $this->skipNested($tokens, $ptr) + 1;

                continue;
            }

            while ($ptr < $groupCloser && $tokens[$ptr]['code'] === T_WHITESPACE) {
                ++$ptr;
            }

            if ($ptr >= $groupCloser || $tokens[$ptr]['code'] !== T_OPEN_PARENTHESIS) {
                continue;
            }

            $closer = $this->intAt($tokens, $ptr, 'parenthesis_closer');

            $attributes[] = [
                'name'      => $name,
                'nameStart' => $nameStart,
                'opener'    => $ptr,
                'closer'    => $closer,
            ];

            $ptr = $closer + 1;
        }

        return $attributes;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function containsComment(array $tokens, int $opener, int $closer): bool
    {
        for ($ptr = $opener + 1; $ptr < $closer; ++$ptr) {
            $code = $tokens[$ptr]['code'];
            assert(is_int($code) || is_string($code));

            if ((Tokens::COMMENT_TOKENS[$code] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param AttributeInfo                    $attribute
     * @param list<ArgumentInfo>               $arguments
     */
    private function fixArguments(File $phpcsFile, array $tokens, array $attribute, array $arguments): void
    {
        $baseIndent     = $this->getLineIndent($tokens, $attribute['nameStart']);
        $argumentIndent = $baseIndent + self::INDENT_SIZE;

        $content = "(\n";

        foreach ($arguments as $argument) {
            $raw   = $this->getTokenContent($tokens, $argument['start'], $argument['end']);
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
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function getLineIndent(array $tokens, int $ptr): int
    {
        $line  = $this->intAt($tokens, $ptr, 'line');
        $first = $ptr;

        while ($first > 0 && $tokens[$first - 1]['line'] === $line) {
            --$first;
        }

        if ($tokens[$first]['code'] === T_WHITESPACE) {
            ++$first;
        }

        return $this->intAt($tokens, $first, 'column') - 1;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function getTokenContent(array $tokens, int $start, int $end): string
    {
        $content = '';

        for ($ptr = $start; $ptr <= $end; ++$ptr) {
            $tokenContent = $tokens[$ptr]['content'];
            assert(is_string($tokenContent));

            $content .= $tokenContent;
        }

        return $content;
    }

    /**
     * Reads an integer entry of a token, such as a line, column or closer pointer.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function intAt(array $tokens, int $ptr, string $key): int
    {
        $value = $tokens[$ptr][$key];
        assert(is_int($value));

        return $value;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @param list<ArgumentInfo>               $arguments
     */
    private function isCorrectlyFormatted(array $tokens, int $opener, int $closer, array $arguments): bool
    {
        $previousEndLine = $this->intAt($tokens, $opener, 'line');

        foreach ($arguments as $argument) {
            if ($this->intAt($tokens, $argument['start'], 'line') <= $previousEndLine) {
                return false;
            }

            $previousEndLine = $this->intAt($tokens, $argument['end'], 'line');
        }

        return $this->intAt($tokens, $closer, 'line') > $previousEndLine;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function isNameToken(array $tokens, int $ptr): bool
    {
        return in_array(
            $tokens[$ptr]['code'],
            [T_STRING, T_NS_SEPARATOR, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED],
            true,
        );
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): int
    {
        /** @var array<int, array<string, mixed>> $tokens */
        $tokens = $phpcsFile->getTokens();

        $groupCloser = $this->intAt($tokens, $stackPtr, 'attribute_closer');

        foreach ($this->collectAttributes($tokens, $stackPtr, $groupCloser) as $attribute) {
            $this->checkAttribute($phpcsFile, $tokens, $attribute);
        }

        return $stackPtr + 1;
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
        if ($delta === 0 || ! str_contains($content, "\n")) {
            return $content;
        }

        $lines = explode("\n", $content);

        foreach ($lines as $index => $line) {
            if ($index === 0 || $line === '') {
                continue;
            }

            if ($delta > 0) {
                $lines[$index] = str_repeat(' ', $delta) . $line;

                continue;
            }

            $leading       = strlen($line) - strlen(ltrim($line, ' '));
            $lines[$index] = substr($line, min($leading, -$delta));
        }

        return implode("\n", $lines);
    }

    /**
     * Returns the closer of the nested structure opened at the given token,
     * or the token itself when it opens nothing.
     *
     * @param array<int, array<string, mixed>> $tokens
     */
    private function skipNested(array $tokens, int $ptr): int
    {
        $token = $tokens[$ptr];

        if ($token['code'] === T_OPEN_PARENTHESIS && ($token['parenthesis_closer'] ?? null) !== null) {
            return $this->intAt($tokens, $ptr, 'parenthesis_closer');
        }

        if ($token['code'] === T_ATTRIBUTE) {
            return $this->intAt($tokens, $ptr, 'attribute_closer');
        }

        if (
            ($token['bracket_opener'] ?? null) !== null
            && ($token['bracket_closer'] ?? null) !== null
            && $token['bracket_opener'] === $ptr
        ) {
            return $this->intAt($tokens, $ptr, 'bracket_closer');
        }

        if (
            ($token['scope_opener'] ?? null) !== null
            && ($token['scope_closer'] ?? null) !== null
            && $token['scope_opener'] === $ptr
        ) {
            return $this->intAt($tokens, $ptr, 'scope_closer');
        }

        return $ptr;
    }
}
