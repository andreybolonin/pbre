<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Internal\Values;

/** A closed expression tree. Dates use elapsed seconds and an explicit clock. */
final readonly class Expression implements \JsonSerializable
{
    private function __construct(
        public string $op,
        public FieldRef|self|int|float|string|null $left = null,
        public FieldRef|self|int|float|string|null $right = null,
    ) {
        foreach ([$left, $right] as $index => $argument) {
            if ($argument instanceof self) {
                $expectsDate = 'seconds_between' === $op || ('add_seconds' === $op && 0 === $index);
                if ($expectsDate !== in_array($argument->op, ['at', 'add_seconds'], true)) {
                    throw new \InvalidArgumentException('Incompatible expression argument for '.$op);
                }
            }
            if (is_float($argument) && !is_finite($argument)) {
                throw new \InvalidArgumentException('Expected a finite operand.');
            }
            if (is_string($argument)) {
                Values::date($argument);
            }
        }
    }

    public static function add(FieldRef|self|int|float $left, FieldRef|self|int|float $right): self
    {
        return new self('add', $left, $right);
    }

    public static function subtract(FieldRef|self|int|float $left, FieldRef|self|int|float $right): self
    {
        return new self('subtract', $left, $right);
    }

    public static function multiply(FieldRef|self|int|float $left, FieldRef|self|int|float $right): self
    {
        return new self('multiply', $left, $right);
    }

    public static function divide(FieldRef|self|int|float $left, FieldRef|self|int|float $right): self
    {
        return new self('divide', $left, $right);
    }

    public static function at(): self
    {
        return new self('at');
    }

    public static function addSeconds(FieldRef|self|string $date, FieldRef|self|int $seconds): self
    {
        return new self('add_seconds', $date, $seconds);
    }

    public static function secondsBetween(FieldRef|self|string $start, FieldRef|self|string $end): self
    {
        return new self('seconds_between', $start, $end);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return 'at' === $this->op ? ['op' => 'at'] : ['op' => $this->op, 'left' => $this->left, 'right' => $this->right];
    }
}
