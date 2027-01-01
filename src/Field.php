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

    public function equalsField(string $path): Condition
    {
        return $this->test('eq', FieldRef::of($path));
    }

    public function notEqualsField(string $path): Condition
    {
        return $this->test('neq', FieldRef::of($path));
    }

    public function greaterThanField(string $path): Condition
    {
        return $this->test('gt', FieldRef::of($path));
    }

    public function greaterThanOrEqualField(string $path): Condition
    {
        return $this->test('gte', FieldRef::of($path));
    }

    public function lessThanField(string $path): Condition
    {
        return $this->test('lt', FieldRef::of($path));
    }

    public function lessThanOrEqualField(string $path): Condition
    {
        return $this->test('lte', FieldRef::of($path));
    }

    public function beforeField(string $path): Condition
    {
        return $this->test('before', FieldRef::of($path));
    }

    public function afterField(string $path): Condition
    {
        return $this->test('after', FieldRef::of($path));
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

    public function startsWith(string|FieldRef|Expression $value): Condition
    {
        return $this->test('starts_with', $value);
    }

    public function endsWith(string|FieldRef|Expression $value): Condition
    {
        return $this->test('ends_with', $value);
    }

    public function before(string|FieldRef|Expression $value): Condition
    {
        return $this->test('before', $value);
    }

    public function after(string|FieldRef|Expression $value): Condition
    {
        return $this->test('after', $value);
    }

    public function olderThanSeconds(int $seconds): Condition
    {
        if ($seconds < 0) {
            throw new \InvalidArgumentException('Expected a non-negative duration.');
        }

        return $this->before(Expression::addSeconds(Expression::at(), -$seconds));
    }

    public function withinLastSeconds(int $seconds): Condition
    {
        if ($seconds < 0) {
            throw new \InvalidArgumentException('Expected a non-negative duration.');
        }

        return $this->window(-$seconds, 0);
    }

    public function withinNextSeconds(int $seconds): Condition
    {
        if ($seconds < 0) {
            throw new \InvalidArgumentException('Expected a non-negative duration.');
        }

        return $this->window(0, $seconds);
    }

    private function window(int $start, int $end): Condition
    {
        $at = Expression::at();

        return Condition::all(
            $this->exists(),
            Condition::not($this->before(0 === $start ? $at : Expression::addSeconds($at, $start))),
            Condition::not($this->after(0 === $end ? $at : Expression::addSeconds($at, $end))),
        );
    }

    public function count(int|FieldRef|Expression $value): Condition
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
