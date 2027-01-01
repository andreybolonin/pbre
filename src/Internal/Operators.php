<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\Condition;
use Pbre\Expression;
use Pbre\FieldRef;
use Pbre\OperatorInterface;

/** @internal */
final class Operators
{
    /** @var array<string, OperatorInterface> */
    private array $custom = [];

    public const array QUANTIFIERS = ['some', 'every', 'none'];
    public const array UNARY = ['exists', 'missing', 'is_null', 'is_true', 'is_false'];

    private const array NON_BINARY = [...self::UNARY, ...self::QUANTIFIERS];

    public function register(string $name, OperatorInterface $operator): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $name)
            || isset($this->custom[$name])
            || null !== $this->validOperand($name, null)
        ) {
            throw new \InvalidArgumentException('Invalid or occupied operator name: '.$name);
        }
        $this->custom[$name] = $operator;
    }

    public function validate(Condition $condition): void
    {
        $op = $condition->operator;
        if ($condition->value instanceof FieldRef || $condition->value instanceof Expression) {
            if (in_array($op, self::NON_BINARY, true)
                || (null === $this->validOperand($op, null) && !isset($this->custom[$op]))) {
                throw new \InvalidArgumentException('Invalid operator for expression: '.$op);
            }

            return;
        }
        $valid = $this->validOperand($op, $condition->value);
        if ('before' === $op || 'after' === $op) {
            Values::date($condition->value);
        }
        if (null === $valid && !isset($this->custom[$op])) {
            throw new \InvalidArgumentException('Unknown operator: '.$op);
        }
        if (false === $valid || (null === $valid && $condition->value instanceof Condition)) {
            throw new \InvalidArgumentException('Invalid operand for '.$condition->field.' '.$op);
        }
    }

    private function validOperand(string $op, mixed $v): ?bool
    {
        return match ($op) {
            'eq', 'neq', 'contains' => !$v instanceof Condition,
            'gt', 'gte', 'lt', 'lte' => self::number($v),
            'starts_with', 'ends_with' => is_string($v),
            'in', 'not_in', 'intersects' => is_array($v) && array_is_list($v),
            'count' => is_int($v) && $v >= 0,
            'between', 'not_between' => self::pair($v) && self::number($v[0]) && self::number($v[1]) && $v[0] <= $v[1],
            'before', 'after' => is_string($v) || $v instanceof \DateTimeInterface,
            'between_dates' => self::pair($v) && Values::date($v[0]) <= Values::date($v[1]),
            'exists', 'missing', 'is_null', 'is_true', 'is_false' => null === $v,
            'every', 'some', 'none' => $v instanceof Condition,
            default => null,
        };
    }

    public function checkOperand(string $op, mixed $value): void
    {
        if (false === $this->validOperand($op, $value)) {
            throw new \InvalidArgumentException('Invalid resolved operand for '.$op);
        }
        if ('before' === $op || 'after' === $op) {
            Values::date($value);
        }
        if (is_float($value) && !is_finite($value)) {
            throw new \InvalidArgumentException('Expected a finite operand.');
        }
    }

    public function checkInput(string $field, string $op, bool $exists, mixed $actual, mixed $operand): void
    {
        if ('exists' === $op || 'missing' === $op) {
            return;
        }
        if (!$exists) {
            throw new \InvalidArgumentException('Missing field: '.$field);
        }
        $valid = match ($op) {
            'gt', 'gte', 'lt', 'lte', 'between', 'not_between' => self::number($actual),
            'is_true', 'is_false' => is_bool($actual),
            'starts_with', 'ends_with' => is_string($actual),
            'intersects', 'count' => is_array($actual),
            'contains' => is_array($actual) || (is_string($actual) && is_string($operand)),
            'some', 'every', 'none' => is_array($actual) && array_is_list($actual),
            'eq', 'neq' => null === $operand || null === $actual || get_debug_type($actual) === get_debug_type($operand),
            default => true,
        };
        if (!$valid) {
            throw new \InvalidArgumentException('Invalid input for '.$field.' '.$op);
        }
    }

    public function matches(string $op, bool $exists, mixed $actual, mixed $v): bool
    {
        if (!$exists) {
            return 'missing' === $op;
        }
        if (isset($this->custom[$op])) {
            return $this->custom[$op]->evaluate($actual, $v);
        }

        return match ($op) {
            'exists' => true,
            'missing' => false,
            'is_null' => null === $actual,
            'is_true' => true === $actual,
            'is_false' => false === $actual,
            'eq' => $actual === $v,
            'neq' => $actual !== $v,
            'gt' => self::number($actual) && $actual > $v,
            'gte' => self::number($actual) && $actual >= $v,
            'lt' => self::number($actual) && $actual < $v,
            'lte' => self::number($actual) && $actual <= $v,
            'in' => in_array($actual, $v, true),
            'not_in' => !in_array($actual, $v, true),
            'contains' => is_array($actual) ? in_array($v, $actual, true) : is_string($actual) && is_string($v) && str_contains($actual, $v),
            'intersects' => is_array($actual) && array_any($actual, static fn (mixed $item): bool => in_array($item, $v, true)),
            'starts_with' => is_string($actual) && str_starts_with($actual, $v),
            'ends_with' => is_string($actual) && str_ends_with($actual, $v),
            'between' => self::number($actual) && $actual >= $v[0] && $actual <= $v[1],
            'not_between' => self::number($actual) && ($actual < $v[0] || $actual > $v[1]),
            'before' => Values::date($actual) < Values::date($v),
            'after' => Values::date($actual) > Values::date($v),
            'between_dates' => self::betweenDates($actual, $v[0], $v[1]),
            'count' => is_array($actual) && count($actual) === $v,
            default => throw new \LogicException('Expected a validated leaf operator.'),
        };
    }

    private static function betweenDates(mixed $actual, mixed $start, mixed $end): bool
    {
        $date = Values::date($actual);

        return $date >= Values::date($start) && $date <= Values::date($end);
    }

    private static function number(mixed $v): bool
    {
        return is_int($v) || (is_float($v) && is_finite($v));
    }

    private static function pair(mixed $v): bool
    {
        return is_array($v) && array_is_list($v) && 2 === count($v);
    }
}
