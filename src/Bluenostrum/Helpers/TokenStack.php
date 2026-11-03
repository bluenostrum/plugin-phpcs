<?php

declare(strict_types=1);

namespace Bluenostrum\Helpers;

use OutOfBoundsException;
use PHP_CodeSniffer\Files\File;
use UnexpectedValueException;

use function array_key_exists;
use function array_key_last;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Typed read access to the token stack of a file.
 *
 * File::getTokens() declares a bare array, so every token and every field
 * read from it is mixed. Each accessor reads one field of one token and
 * checks its type, throwing when the token or the field is missing or holds
 * a value PHP_CodeSniffer never stores there.
 */
final readonly class TokenStack
{
    /** @param array<mixed> $tokens */
    public function __construct(private array $tokens)
    {
    }

    /** Returns the token code: a T_* constant or, for a few tokens, a string. */
    public function code(int $ptr): int|string
    {
        $token = $this->token($ptr);

        if (array_key_exists('code', $token) && (is_int($token['code']) || is_string($token['code']))) {
            return $token['code'];
        }

        throw $this->missingField($ptr, 'code');
    }

    public function column(int $ptr): int
    {
        return $this->integer($ptr, 'column');
    }

    public function content(int $ptr): string
    {
        $token = $this->token($ptr);

        if (array_key_exists('content', $token) && is_string($token['content'])) {
            return $token['content'];
        }

        throw $this->missingField($ptr, 'content');
    }

    /** Returns the concatenated content of the tokens from $start to $end, both included. */
    public function contentBetween(int $start, int $end): string
    {
        $content = '';

        for ($ptr = $start; $ptr <= $end; ++$ptr) {
            $content .= $this->content($ptr);
        }

        return $content;
    }

    public function exists(int $ptr): bool
    {
        return is_array($this->tokens[$ptr] ?? null);
    }

    private function findInteger(int $ptr, string $field): int|null
    {
        $token = $this->token($ptr);

        return array_key_exists($field, $token) && is_int($token[$field]) ? $token[$field] : null;
    }

    /**
     * Returns the position stored in a field the token may lack, such as
     * `scope_opener` on a declaration without a body, or null when it has none.
     */
    public function findPointer(int $ptr, string $field): int|null
    {
        return $this->findInteger($ptr, $field);
    }

    public static function fromFile(File $phpcsFile): self
    {
        return new self($phpcsFile->getTokens());
    }

    private function integer(int $ptr, string $field): int
    {
        return $this->findInteger($ptr, $field) ?? throw $this->missingField($ptr, $field);
    }

    public function level(int $ptr): int
    {
        return $this->integer($ptr, 'level');
    }

    public function line(int $ptr): int
    {
        return $this->integer($ptr, 'line');
    }

    private function missingField(int $ptr, string $field): UnexpectedValueException
    {
        return new UnexpectedValueException(sprintf('Token %d has no valid "%s" field.', $ptr, $field));
    }

    /**
     * Returns the opening parenthesis of the innermost parentheses the token lies in, from its
     * `nested_parenthesis`, or null when it lies in none.
     */
    public function parenthesis(int $ptr): int|null
    {
        $token = $this->token($ptr);

        $opener = array_key_exists('nested_parenthesis', $token) && is_array($token['nested_parenthesis'])
            ? array_key_last($token['nested_parenthesis'])
            : null;

        return is_int($opener) ? $opener : null;
    }

    /**
     * Returns the position stored in a field the token is known to carry,
     * such as `scope_closer`, `attribute_opener` or `parenthesis_closer`.
     */
    public function pointer(int $ptr, string $field): int
    {
        return $this->integer($ptr, $field);
    }

    /** @return array<mixed> */
    private function token(int $ptr): array
    {
        if (array_key_exists($ptr, $this->tokens) && is_array($this->tokens[$ptr])) {
            return $this->tokens[$ptr];
        }

        throw new OutOfBoundsException(sprintf('There is no token at position %d.', $ptr));
    }
}
