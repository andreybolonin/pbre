<?php

declare(strict_types=1);

namespace Pbre\Internal;

/** @internal */
final class Values
{
    public static function path(string $field): void
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$/D', $field)) {
            throw new \InvalidArgumentException('Invalid field path: '.$field);
        }
    }

    public static function validate(mixed $value, int $depth = 0): void
    {
        if ($depth > 32 || is_object($value) || is_resource($value) || (is_float($value) && !is_finite($value))) {
            throw new \InvalidArgumentException('Expected finite JSON data up to 32 levels deep.');
        }
        if (is_array($value)) {
            $list = array_is_list($value);
            foreach ($value as $key => $item) {
                if ((!$list && !is_string($key)) || null !== \ReflectionReference::fromArrayElement($value, $key)) {
                    throw new \InvalidArgumentException('Expected a list or a map with string keys and no references.');
                }
                self::validate($item, $depth + 1);
            }
        }
    }

    public static function date(mixed $value): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        if (is_string($value) && preg_match('/^\d{4}-\d\d-\d\d(?:T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d))?$/D', $value)) {
            $date = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            if (false === \DateTimeImmutable::getLastErrors()) {
                return $date;
            }
        }

        throw new \InvalidArgumentException('Expected YYYY-MM-DD or an ISO timestamp with an explicit time zone.');
    }
}
