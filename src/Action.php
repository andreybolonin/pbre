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
        foreach ($parameters as $key => $value) {
            if (!is_string($key) || null !== \ReflectionReference::fromArrayElement($parameters, $key)) {
                throw new \InvalidArgumentException('Action parameters must have string keys.');
            }
            Internal\Values::validate($value);
        }
        $this->parameters = $parameters;
    }

    /** @param array<string, mixed> $parameters */
    public static function create(string $type, array $parameters = []): self
    {
        return new self($type, $parameters);
    }

    /** @return array{type: string, parameters: object} */
    public function jsonSerialize(): array
    {
        return ['type' => $this->type, 'parameters' => (object) $this->parameters];
    }
}
