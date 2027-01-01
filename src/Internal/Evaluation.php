<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\ActionSchema;
use Pbre\AmbiguousDecision;
use Pbre\Condition;
use Pbre\Context;
use Pbre\ContextProvider;
use Pbre\Decision;
use Pbre\Expression;
use Pbre\FieldRef;
use Pbre\Rule;
use Pbre\RuleSet;
use Pbre\Strategy;

/** @internal One evaluation owns all mutable state, including optional diagnostics. */
final readonly class Evaluation
{
    private Resolver $resolver;

    /** @param list<string> $sensitive */
    public function __construct(
        private Operators $operators,
        private bool $trace,
        private bool $diagnostic,
        private array $sensitive,
        private ?ActionSchema $actionSchema,
        private bool $strict,
        private ?\DateTimeInterface $at,
    ) {
        $this->resolver = new Resolver($at);
    }

    public function run(RuleSet $set, Context $context): Decision
    {
        $started = hrtime(true);
        $rules = $set->rules;
        if (in_array($set->strategy, [Strategy::HighestPriority, Strategy::AllMatches, Strategy::Unique], true)) {
            usort($rules, static fn (Rule $a, Rule $b): int => $b->priority <=> $a->priority);
        }

        $matches = $actions = $log = $groups = [];
        $stop = false;
        foreach ($rules as $rule) {
            $reason = match (true) {
                $stop => 'strategy',
                !$rule->enabled => 'disabled',
                null !== $rule->exclusiveGroup && isset($groups[$rule->exclusiveGroup]) => 'exclusive_group',
                !$this->active($rule, $this->at) => 'outside_window',
                default => null,
            };
            $node = [];
            $hit = null === $reason && $this->check($rule->condition(), $context, '', $node);
            if ($this->trace) {
                $log[] = [
                    'id' => $rule->id,
                    'status' => null !== $reason ? 'skipped' : ($hit ? 'matched' : 'failed'),
                    'reason' => $reason,
                    'condition' => $node,
                ];
            }
            if (!$hit) {
                continue;
            }

            if (Strategy::Unique === $set->strategy && $matches) {
                throw new AmbiguousDecision('Multiple rules matched: '.$matches[0].', '.$rule->id);
            }
            $matches[] = $rule->id;
            foreach ($rule->actions as $action) {
                $actions[] = $action;
            }
            if (null !== $rule->exclusiveGroup) {
                $groups[$rule->exclusiveGroup] = true;
            }
            $stop = Strategy::FirstMatch === $set->strategy || Strategy::HighestPriority === $set->strategy;
            if ($stop && !$this->trace) {
                break;
            }
        }

        $plan = [];
        foreach ($matches ? $actions : $set->fallback as $template) {
            $action = $this->resolver->action($template, $context);
            $this->actionSchema?->validate($action);
            $plan[] = $action;
        }

        return new Decision($matches, $plan, $log, (hrtime(true) - $started) / 1e6);
    }

    private function active(Rule $rule, ?\DateTimeInterface $at): bool
    {
        if (null === $rule->from && null === $rule->until) {
            return true;
        }
        if (null === $at) {
            throw new \InvalidArgumentException('Provide an evaluation time for '.$rule->id);
        }

        return (null === $rule->from || $at >= Values::date($rule->from))
            && (null === $rule->until || $at < Values::date($rule->until));
    }

    /** @param array<string, mixed> $node */
    private function check(Condition $c, Context $context, string $prefix, array &$node): bool
    {
        $op = $c->operator;
        $children = [];
        if (null === $c->field) {
            $result = 'all' === $op;
            $finished = false;
            foreach ($c->children as $child) {
                $branch = [];
                if ($finished && !$this->diagnostic) {
                    $children[] = [
                        'field' => null === $child->field ? null : $prefix.$child->field,
                        'operator' => $child->operator,
                        'status' => 'skipped',
                        'reason' => 'short_circuit',
                    ];
                    continue;
                }
                $hit = $this->check($child, $context, $prefix, $branch);
                if ($this->trace) {
                    $children[] = $branch;
                }
                $result = match ($op) {
                    'all' => $result && $hit,
                    'any' => $result || $hit,
                    'not' => !$hit,
                    default => throw new \LogicException('Invalid logical operator.'),
                };
                $finished = 'all' === $op ? !$result : $result;
                if ($finished && !$this->trace) {
                    break;
                }
            }
        } else {
            [$exists, $actual] = $context->lookup($c->field);
            $field = $prefix.$c->field;
            $dynamic = $c->value instanceof FieldRef || $c->value instanceof Expression;
            $operand = $dynamic ? $this->resolver->resolve($c->value, $context) : $c->value;
            if ($dynamic) {
                $this->operators->checkOperand($op, $operand);
            }
            if ($this->strict) {
                $this->operators->checkInput($field, $op, $exists, $actual, $operand);
            }
            if ($c->value instanceof Condition) {
                $result = is_array($actual) && array_is_list($actual) && $this->quantify($op, $c->value, $actual, $field, $children);
            } else {
                $result = $this->operators->matches($op, $exists, $actual, $operand);
            }
            if ($this->trace) {
                $masked = $this->sensitive($field) || ($dynamic && $this->sensitiveOperand($c->value, $prefix));
                $expected = $dynamic ? self::display($operand) : ($operand instanceof Condition ? '[condition]' : $operand);
                $node = [
                    'field' => $field,
                    'exists' => $exists,
                    'actual' => $masked ? '[redacted]' : ($exists ? self::display($actual) : '[missing]'),
                    'expected' => $masked ? '[redacted]' : $expected,
                ];
                if ($dynamic && !$masked) {
                    $node['expression'] = $c->value->jsonSerialize();
                }
                if (in_array($op, Operators::UNARY, true)) {
                    unset($node['expected']);
                }
            }
        }
        if ($this->trace) {
            $node += ['operator' => $op, 'status' => $result ? 'matched' : 'failed', 'children' => $children];
        }

        return $result;
    }

    /**
     * @param list<mixed> $items
     * @param list<array<string, mixed>> $children
     */
    private function quantify(string $op, Condition $test, array $items, string $field, array &$children): bool
    {
        $result = 'some' !== $op;
        foreach ($items as $index => $item) {
            $branch = [];
            $row = $item instanceof ContextProvider ? $item->toRuleContext() : $item;
            $hit = $this->check($test, new Context(is_array($row) ? $row : ['value' => $row]), $field.'.', $branch);
            if ($this->trace) {
                $children[] = ['index' => $index] + $branch;
            }
            if ('every' === $op ? !$hit : $hit) {
                $result = 'some' === $op;
                if (!$this->diagnostic) {
                    break;
                }
            }
        }

        return $result;
    }

    private function sensitive(string $field): bool
    {
        return array_any($this->sensitive, static fn (string $path): bool => $path === $field || str_starts_with($field, $path.'.') || str_starts_with($path, $field.'.'));
    }

    private function sensitiveOperand(mixed $value, string $prefix): bool
    {
        if ($value instanceof FieldRef) {
            return $this->sensitive($prefix.$value->path);
        }

        return $value instanceof Expression && ($this->sensitiveOperand($value->left, $prefix) || $this->sensitiveOperand($value->right, $prefix));
    }

    private static function display(mixed $actual): mixed
    {
        return match (true) {
            $actual instanceof \DateTimeInterface => $actual->format(\DateTimeInterface::RFC3339_EXTENDED),
            is_array($actual) => ['count' => count($actual)],
            is_object($actual), is_resource($actual), is_float($actual) && !is_finite($actual) => get_debug_type($actual),
            default => $actual,
        };
    }
}
