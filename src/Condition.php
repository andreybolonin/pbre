<?php

declare(strict_types=1);

namespace Pbre;

final readonly class Condition
{
    /** @param list<self> $children */
    private function __construct(
        public ?string $field,
        public string $operator,
        public mixed $value = null,
        public array $children = [],
    ) {
    }

    public static function field(string $path): Field
    {
        return new Field($path);
    }

    public static function compare(string $field, string $operator, mixed $value = null): self
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$/D', $field)) {
            throw new \InvalidArgumentException('Invalid field path: '.$field);
        }
        if (!$value instanceof self) {
            Internal\Values::validate($value);
        }

        return new self($field, $operator, $value);
    }

    public static function all(self $first, self ...$rest): self
    {
        return new self(null, 'all', children: [$first, ...array_values($rest)]);
    }

    public static function any(self $first, self ...$rest): self
    {
        return new self(null, 'any', children: [$first, ...array_values($rest)]);
    }

    public static function not(self $condition): self
    {
        return new self(null, 'not', children: [$condition]);
    }
}
