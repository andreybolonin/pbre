<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Internal\FieldSpec;

final readonly class ContextSchema
{
    /** @var array<string, FieldSpec> */
    private array $specs;

    /** @param array<array-key, mixed> $fields Dot paths, with [] for each list element. */
    public function __construct(array $fields)
    {
        $specs = [];
        foreach ($fields as $path => $definition) {
            if (!is_string($path) || !preg_match('/^[a-zA-Z0-9_-]+(?:\[\])?(?:\.[a-zA-Z0-9_-]+(?:\[\])?)*$/D', $path)) {
                throw new \InvalidArgumentException('Invalid schema path: '.$path);
            }
            $specs[$path] = new FieldSpec($definition);
        }
        $this->specs = $specs;
    }

    public function declares(string $path): bool
    {
        return isset($this->specs[$path]);
    }

    public function validate(Context $context): void
    {
        foreach ($this->specs as $path => $spec) {
            $this->validatePath($context, $path, $spec, $path);
        }
    }

    private function validatePath(Context $context, string $path, FieldSpec $spec, string $label): void
    {
        $parts = explode('[]', $path, 2);
        [$found, $value] = $context->lookup($parts[0]);
        if (!isset($parts[1])) {
            $spec->check($label, $found, $value);

            return;
        }
        if (!$found || !is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException('Expected list for '.$label);
        }
        foreach ($value as $item) {
            if ('' === $parts[1]) {
                $spec->check($label, true, $item);
                continue;
            }
            $row = $item instanceof ContextProvider ? $item->toRuleContext() : $item;
            $this->validatePath(new Context(is_array($row) ? $row : ['value' => $row]), substr($parts[1], 1), $spec, $label);
        }
    }
}
