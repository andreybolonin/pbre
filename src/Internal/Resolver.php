<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\Action;
use Pbre\Context;
use Pbre\Expression;
use Pbre\FieldRef;

/** @internal Resolve only selected action plans and visited conditions. */
final readonly class Resolver
{
    public function __construct(private ?\DateTimeInterface $at)
    {
    }

    public function action(Action $action, Context $context): Action
    {
        $parameters = $action->parameters;
        $changed = false;
        foreach ($parameters as $key => $value) {
            if ($value instanceof FieldRef || $value instanceof Expression) {
                $resolved = $this->resolve($value, $context);
                if ($resolved instanceof \DateTimeInterface) {
                    $resolved = self::timestamp($resolved);
                }
                Values::validate($resolved);
                $parameters[$key] = $resolved;
                $changed = true;
            }
        }

        return $changed ? Action::create($action->type, $parameters) : $action;
    }

    public function resolve(mixed $value, Context $context): mixed
    {
        if ($value instanceof FieldRef) {
            [$exists, $actual] = $context->lookup($value->path);
            if (!$exists) {
                throw new \InvalidArgumentException('Missing referenced field: '.$value->path);
            }

            return $actual;
        }
        if (!$value instanceof Expression) {
            return $value;
        }
        if ('at' === $value->op) {
            return self::timestamp($this->at ?? throw new \InvalidArgumentException('Provide an evaluation time for at.'));
        }
        $a = $this->resolve($value->left, $context);
        $b = $this->resolve($value->right, $context);

        return match ($value->op) {
            'add_seconds' => self::shift(Values::date($a), $b),
            'seconds_between' => self::elapsed(Values::date($a), Values::date($b)),
            default => self::arithmetic($value->op, $a, $b),
        };
    }

    private static function timestamp(\DateTimeInterface $date): string
    {
        $utc = \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('UTC'));
        $result = $utc->format('Y-m-d\TH:i:s.u\Z');
        Values::date($result);

        return $result;
    }

    private static function shift(\DateTimeImmutable $date, mixed $seconds): string
    {
        if (!is_int($seconds) || abs($seconds) > 315_569_520_000) {
            throw new \InvalidArgumentException('Expected a whole number of seconds in the supported date range.');
        }

        return self::timestamp($date->setTimezone(new \DateTimeZone('UTC'))->modify($seconds.' seconds'));
    }

    private static function elapsed(\DateTimeImmutable $start, \DateTimeImmutable $end): int|float
    {
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        $micros = (int) $end->format('u') - (int) $start->format('u');

        return 0 === $micros ? $seconds : $seconds + $micros / 1_000_000;
    }

    private static function arithmetic(string $op, mixed $a, mixed $b): int|float
    {
        if (!(is_int($a) || is_float($a)) || !(is_int($b) || is_float($b)) || !is_finite($a) || !is_finite($b)) {
            throw new \InvalidArgumentException('Arithmetic requires finite numbers.');
        }
        if ('divide' === $op && 0 == $b) {
            throw new \InvalidArgumentException('Division by zero.');
        }
        $result = match ($op) {
            'add' => $a + $b,
            'subtract' => $a - $b,
            'multiply' => $a * $b,
            'divide' => $a / $b,
            default => throw new \LogicException('Unknown expression.'),
        };
        // PHP promotes overflowing integer operations to float. Only fractional division may do so.
        $integerOverflow = is_int($a) && is_int($b) && is_float($result)
            && ('divide' !== $op || (PHP_INT_MIN === $a && -1 === $b));
        if ($integerOverflow || !is_finite($result)) {
            throw new \InvalidArgumentException('Arithmetic overflow.');
        }

        return $result;
    }
}
