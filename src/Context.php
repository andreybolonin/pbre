<?php

declare(strict_types=1);

namespace Pbre;

final readonly class Context
{
    /** @param array<array-key, mixed> $data */
    public function __construct(private array $data)
    {
    }

    /** @return array{bool, mixed} */
    public function lookup(string $path): array
    {
        $value = $this->data;
        foreach (explode('.', $path) as $key) {
            if ($value instanceof ContextProvider) {
                $value = $value->toRuleContext();
            }
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return [false, null];
            }
            $value = $value[$key];
        }

        return [true, $value];
    }
}
