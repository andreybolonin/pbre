<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleSet;

/** @internal */
final readonly class Validator
{
    /**
     * @param list<string>|null $fields
     * @param list<string>|null $actions
     */
    public function __construct(
        private Operators $operators,
        private ?array $fields,
        private ?array $actions,
        private int $maxDepth,
        private int $maxConditions,
    ) {
        if ($maxDepth < 1 || $maxDepth > 64 || $maxConditions < 1) {
            throw new \InvalidArgumentException('Expected depth 1–64 and a positive condition limit.');
        }
    }

    public function validate(Rule|RuleSet $definition): void
    {
        $remaining = $this->maxConditions;
        $seen = [];
        foreach ($definition instanceof RuleSet ? $definition->rules : [$definition] as $rule) {
            if (isset($seen[$rule->id])) {
                throw new \InvalidArgumentException('Duplicate rule ID: '.$rule->id);
            }
            $seen[$rule->id] = true;
            if (!$rule->actions) {
                throw new \InvalidArgumentException('Missing actions on '.$rule->id);
            }
            $this->condition($rule->condition(), '', 1, $remaining);
            $this->actions($rule->actions);
        }
        if ($definition instanceof RuleSet) {
            $this->actions($definition->fallback);
        }
    }

    private function condition(Condition $node, string $prefix, int $depth, int &$remaining): void
    {
        if ($depth > $this->maxDepth || --$remaining < 0) {
            throw new \InvalidArgumentException('Condition depth or count limit exceeded.');
        }
        if (null === $node->field) {
            foreach ($node->children as $child) {
                $this->condition($child, $prefix, $depth + 1, $remaining);
            }

            return;
        }
        $path = $prefix.$node->field;
        if (null !== $this->fields && !in_array($path, $this->fields, true)) {
            throw new \InvalidArgumentException('Field is not allowed: '.$path);
        }
        $this->operators->validate($node);
        if ($node->value instanceof Condition) {
            $this->condition($node->value, $path.'.', $depth + 1, $remaining);
        }
    }

    /** @param list<Action> $actions */
    private function actions(array $actions): void
    {
        foreach ($actions as $action) {
            if (null !== $this->actions && !in_array($action->type, $this->actions, true)) {
                throw new \InvalidArgumentException('Action is not allowed: '.$action->type);
            }
        }
    }
}
