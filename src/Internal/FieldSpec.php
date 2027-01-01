<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\Expression;
use Pbre\FieldRef;

/** @internal Shared by input and action contracts. */
final readonly class FieldSpec
{
    private const array TYPES = ['int', 'number', 'bool', 'string', 'date', 'list', 'array'];

    private string $type;
    private bool $required;
    private bool $nullable;
    /** @var list<mixed>|null */
    private ?array $enum;

    public function __construct(mixed $definition)
    {
        $spec = is_string($definition) ? ['type' => $definition] : $definition;
        if (!is_array($spec) || array_diff(array_keys($spec), ['type', 'required', 'nullable', 'enum'])
            || !in_array($spec['type'] ?? null, self::TYPES, true)
            || (array_key_exists('required', $spec) && !is_bool($spec['required']))
            || (array_key_exists('nullable', $spec) && !is_bool($spec['nullable']))
            || (array_key_exists('enum', $spec) && (!is_array($spec['enum']) || !array_is_list($spec['enum']) || !$spec['enum']))) {
            throw new \InvalidArgumentException('Invalid field specification.');
        }
        $this->type = $spec['type'];
        $this->required = $spec['required'] ?? true;
        $this->nullable = $spec['nullable'] ?? false;
        $this->enum = $spec['enum'] ?? null;
        foreach ($this->enum ?? [] as $item) {
            Values::validate($item);
            if (!$this->accepts($item)) {
                throw new \InvalidArgumentException('Enum entry does not match the declared type.');
            }
        }
    }

    public function check(string $name, bool $exists, mixed $value, bool $template = false): void
    {
        if (!$exists) {
            if ($this->required) {
                throw new \InvalidArgumentException('Missing required field: '.$name);
            }

            return;
        }
        if ($template && ($value instanceof FieldRef || $value instanceof Expression)) {
            return;
        }
        if (!$this->accepts($value) || (null !== $value && null !== $this->enum && !in_array($value, $this->enum, true))) {
            throw new \InvalidArgumentException('Invalid value for '.$name.' (expected '.$this->type.').');
        }
    }

    private function accepts(mixed $value): bool
    {
        if (null === $value) {
            return $this->nullable;
        }

        return match ($this->type) {
            'int' => is_int($value),
            'number' => is_int($value) || (is_float($value) && is_finite($value)),
            'bool' => is_bool($value),
            'string' => is_string($value),
            'date' => self::validDate($value),
            'list' => is_array($value) && array_is_list($value),
            'array' => is_array($value),
            default => false,
        };
    }

    private static function validDate(mixed $value): bool
    {
        try {
            Values::date($value);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
