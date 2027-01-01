<?php

declare(strict_types=1);

namespace Pbre;

final readonly class Action implements \JsonSerializable
{
    /** @var array<string, mixed> */
    public array $parameters;

    /** @param array<array-key, mixed> $parameters */
    private function __construct(public string $type, array $parameters)
    {
        if ('' === trim($type)) {
            throw new \InvalidArgumentException('An action needs a type.');
        }
        // Use the same order as the JSON representation, including after publication.
        $bindings = [];
        foreach ($parameters as $key => $value) {
            if (!is_string($key) || null !== \ReflectionReference::fromArrayElement($parameters, $key)) {
                throw new \InvalidArgumentException('Action parameters must have string keys.');
            }
            if ($value instanceof FieldRef || $value instanceof Expression) {
                $bindings[$key] = $value;
                unset($parameters[$key]);
            } else {
                Internal\Values::validate($value);
            }
        }
        $this->parameters = $parameters + $bindings;
    }

    /** @param array<string, mixed> $parameters */
    public static function create(string $type, array $parameters = []): self
    {
        return new self($type, $parameters);
    }

    /** @return array{type: string, parameters: object, bindings?: object} */
    public function jsonSerialize(): array
    {
        $parameters = $this->parameters;
        $bindings = [];
        foreach ($parameters as $name => $value) {
            if ($value instanceof FieldRef || $value instanceof Expression) {
                $bindings[$name] = $value;
                unset($parameters[$name]);
            }
        }
        $result = ['type' => $this->type, 'parameters' => (object) $parameters];
        if ($bindings) {
            $result['bindings'] = (object) $bindings;
        }

        return $result;
    }
}
