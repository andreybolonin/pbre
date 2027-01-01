<?php

declare(strict_types=1);

namespace Pbre;

final readonly class Field
{
    public function __construct(private string $path)
    {
    }

    public function test(string $operator, mixed $operand = null): Condition
    {
        return Condition::compare($this->path, $operator, $operand);
    }

    public function equals(mixed $value): Condition
    {
        return $this->test('eq', $value);
    }

    public function notEquals(mixed $value): Condition
    {
        return $this->test('neq', $value);
    }

    public function greaterThan(mixed $value): Condition
    {
        return $this->test('gt', $value);
    }

    public function greaterThanOrEqual(mixed $value): Condition
    {
        return $this->test('gte', $value);
    }

    public function lessThan(mixed $value): Condition
    {
        return $this->test('lt', $value);
    }

    public function lessThanOrEqual(mixed $value): Condition
    {
        return $this->test('lte', $value);
    }

    public function in(mixed $value): Condition
    {
        return $this->test('in', $value);
    }

    public function notIn(mixed $value): Condition
    {
        return $this->test('not_in', $value);
    }

    public function contains(mixed $value): Condition
    {
        return $this->test('contains', $value);
    }

    public function intersects(mixed $value): Condition
    {
        return $this->test('intersects', $value);
    }

    public function startsWith(string $value): Condition
    {
        return $this->test('starts_with', $value);
    }

    public function endsWith(string $value): Condition
    {
        return $this->test('ends_with', $value);
    }

    public function before(string $value): Condition
    {
        return $this->test('before', $value);
    }

    public function after(string $value): Condition
    {
        return $this->test('after', $value);
    }

    public function count(int $value): Condition
    {
        return $this->test('count', $value);
    }

    public function some(Condition $value): Condition
    {
        return $this->test('some', $value);
    }

    public function every(Condition $value): Condition
    {
        return $this->test('every', $value);
    }

    public function none(Condition $value): Condition
    {
        return $this->test('none', $value);
    }

    public function exists(): Condition
    {
        return $this->test('exists');
    }

    public function missing(): Condition
    {
        return $this->test('missing');
    }

    public function isNull(): Condition
    {
        return $this->test('is_null');
    }

    public function isTrue(): Condition
    {
        return $this->test('is_true');
    }

    public function isFalse(): Condition
    {
        return $this->test('is_false');
    }

    public function between(int|float $min, int|float $max): Condition
    {
        return $this->test('between', [$min, $max]);
    }

    public function notBetween(int|float $min, int|float $max): Condition
    {
        return $this->test('not_between', [$min, $max]);
    }

    public function betweenDates(string $start, string $end): Condition
    {
        return $this->test('between_dates', [$start, $end]);
    }
}
