<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Internal\FieldSpec;

final readonly class ActionSchema
{
    /** @var array<string, array<string, FieldSpec>> */
    private array $actions;

    /** @param array<array-key, mixed> $actions Map each allowed action name to its parameter specifications. */
    public function __construct(array $actions)
    {
        $result = [];
        foreach ($actions as $type => $parameters) {
            if (!is_string($type) || '' === trim($type) || !is_array($parameters)) {
                throw new \InvalidArgumentException('Expected an action name and parameter map.');
            }
            $result[$type] = [];
            foreach ($parameters as $key => $definition) {
                if (!is_string($key) || '' === trim($key)) {
                    throw new \InvalidArgumentException('Expected a parameter name.');
                }
                $result[$type][$key] = new FieldSpec($definition);
            }
        }
        $this->actions = $result;
    }

    public function validate(Action $action, bool $template = false): void
    {
        $specs = $this->actions[$action->type] ?? throw new \InvalidArgumentException('Undeclared action: '.$action->type);
        if ($extra = array_diff_key($action->parameters, $specs)) {
            throw new \InvalidArgumentException('Unknown parameter: '.$action->type.'.'.array_key_first($extra));
        }
        foreach ($specs as $key => $spec) {
            $spec->check($action->type.'.'.$key, array_key_exists($key, $action->parameters), $action->parameters[$key] ?? null, $template);
        }
    }
}
