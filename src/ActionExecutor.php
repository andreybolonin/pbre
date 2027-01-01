<?php

declare(strict_types=1);

namespace Pbre;

final class ActionExecutor
{
    /** @var array<string, \Closure(Action): void> */
    private array $handlers = [];

    public function __construct(private readonly ?ActionSchema $schema = null)
    {
    }

    /** @param \Closure(Action): void $handler */
    public function register(string $type, \Closure $handler): void
    {
        if (isset($this->handlers[$type])) {
            throw new \InvalidArgumentException('Duplicate handler for '.$type);
        }
        $this->handlers[$type] = $handler;
    }

    public function execute(Decision $decision): void
    {
        // Check the whole plan before allowing the first side effect.
        foreach ($decision->actions() as $action) {
            $this->schema?->validate($action);
            foreach ($action->parameters as $value) {
                if ($value instanceof FieldRef || $value instanceof Expression) {
                    throw new \LogicException('Unresolved action parameter on '.$action->type);
                }
            }
            if (!isset($this->handlers[$action->type])) {
                throw new \LogicException('No handler for '.$action->type);
            }
        }

        foreach ($decision->actions() as $action) {
            ($this->handlers[$action->type])($action);
        }
    }
}
