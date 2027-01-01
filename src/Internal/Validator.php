<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\Action;
use Pbre\ActionSchema;
use Pbre\Condition;
use Pbre\ContextSchema;
use Pbre\Expression;
use Pbre\FieldRef;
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
        private ?ContextSchema $contextSchema,
        private ?ActionSchema $actionSchema,
        private bool $strict,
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
            $this->actions($rule->actions, $remaining);
        }
        if ($definition instanceof RuleSet) {
            $this->actions($definition->fallback, $remaining);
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
        $this->field($path);
        $this->operators->validate($node);
        if ($node->value instanceof Condition) {
            $this->condition($node->value, $path.'[].', $depth + 1, $remaining);
        } elseif ($node->value instanceof FieldRef || $node->value instanceof Expression) {
            $this->expression($node->value, $prefix, $depth + 1, $remaining);
        }
    }

    private function field(string $path): void
    {
        if (null !== $this->fields && !in_array(str_replace('[]', '', $path), $this->fields, true)) {
            throw new \InvalidArgumentException('Field is not allowed: '.$path);
        }
        if ($this->strict && null !== $this->contextSchema && !$this->contextSchema->declares($path)) {
            throw new \InvalidArgumentException('Undeclared context path: '.$path);
        }
    }

    private function expression(FieldRef|Expression $expression, string $prefix, int $depth, int &$remaining): void
    {
        if ($depth > $this->maxDepth || --$remaining < 0) {
            throw new \InvalidArgumentException('Expression depth or count limit exceeded.');
        }
        if ($expression instanceof FieldRef) {
            $this->field($prefix.$expression->path);

            return;
        }
        if ('divide' === $expression->op && (0 === $expression->right || 0.0 === $expression->right)) {
            throw new \InvalidArgumentException('Division by zero.');
        }
        foreach ([$expression->left, $expression->right] as $argument) {
            if ($argument instanceof Expression || $argument instanceof FieldRef) {
                $this->expression($argument, $prefix, $depth + 1, $remaining);
            }
        }
    }

    /** @param list<Action> $actions */
    private function actions(array $actions, int &$remaining): void
    {
        foreach ($actions as $action) {
            if (null !== $this->actions && !in_array($action->type, $this->actions, true)) {
                throw new \InvalidArgumentException('Action is not allowed: '.$action->type);
            }
            $this->actionSchema?->validate($action, template: true);
            foreach ($action->parameters as $value) {
                if ($value instanceof FieldRef || $value instanceof Expression) {
                    $this->expression($value, '', 1, $remaining);
                }
            }
        }
    }
}
