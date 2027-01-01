<?php

declare(strict_types=1);

namespace Pbre\Internal;

use Pbre\Action;
use Pbre\Condition;
use Pbre\Expression;
use Pbre\FieldRef;
use Pbre\Rule;
use Pbre\RuleSet;
use Pbre\Strategy;

/** @internal */
final class JsonCodec
{
    public static function decode(string $json): Rule|RuleSet
    {
        $root = json_decode($json, false, 192, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (!$root instanceof \stdClass || 1 !== ($root->schemaVersion ?? null)) {
            throw new \InvalidArgumentException('Expected an object with schemaVersion 1.');
        }
        unset($root->schemaVersion);
        if (!property_exists($root, 'rules')) {
            return self::rule($root);
        }

        self::shape($root, ['id' => 'string', 'rules' => 'array'], ['strategy' => 'string', 'fallback' => 'array']);
        $strategy = Strategy::tryFrom($root->strategy ?? 'all_matches') ?? throw new \InvalidArgumentException('Unknown strategy.');
        $set = RuleSet::create($root->id)->strategy($strategy);
        if ($root->rules) {
            $set = $set->add(...array_map(self::rule(...), $root->rules));
        }
        if (isset($root->fallback)) {
            $set = $set->fallback(...self::actions($root->fallback));
        }

        return $set;
    }

    public static function encode(Rule|RuleSet $definition): string
    {
        $data = $definition instanceof Rule ? self::encodeRule($definition) : [
            'id' => $definition->id,
            'strategy' => $definition->strategy->value,
            'rules' => array_map(self::encodeRule(...), $definition->rules),
        ];
        if ($definition instanceof RuleSet && $definition->fallback) {
            $data['fallback'] = $definition->fallback;
        }

        return json_encode(['schemaVersion' => 1] + $data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION, 192);
    }

    private static function rule(mixed $data): Rule
    {
        self::shape($data, ['id' => 'string', 'conditions' => 'stdClass', 'actions' => 'array'], [
            'name' => 'string', 'priority' => 'int', 'enabled' => 'bool',
            'exclusiveGroup' => 'string', 'from' => 'string', 'until' => 'string',
        ]);
        $rule = Rule::create($data->id, $data->name ?? null)
            ->when(self::condition($data->conditions))
            ->then(...self::actions($data->actions))
            ->priority($data->priority ?? 0)
            ->enabled($data->enabled ?? true)
            ->validDuring($data->from ?? null, $data->until ?? null);

        return isset($data->exclusiveGroup) ? $rule->exclusiveGroup($data->exclusiveGroup) : $rule;
    }

    private static function condition(mixed $data): Condition
    {
        if (!$data instanceof \stdClass) {
            throw new \InvalidArgumentException('Expected a condition object.');
        }
        foreach (['all', 'any', 'not'] as $group) {
            if (!property_exists($data, $group)) {
                continue;
            }
            self::shape($data, [$group => 'not' === $group ? 'stdClass' : 'array']);
            if ('not' === $group) {
                return Condition::not(self::condition($data->not));
            }
            if (!$data->$group) {
                throw new \InvalidArgumentException('Empty condition group.');
            }
            $children = array_map(self::condition(...), $data->$group);

            return 'all' === $group ? Condition::all(...$children) : Condition::any(...$children);
        }

        self::shape($data, ['field' => 'string', 'operator' => 'string'], ['value' => 'mixed', 'expression' => 'stdClass']);
        $op = $data->operator;
        if (isset($data->expression)) {
            if (property_exists($data, 'value')) {
                throw new \InvalidArgumentException('Cannot combine value and expression.');
            }

            return Condition::compare($data->field, $op, self::expression($data->expression));
        }
        if (in_array($op, Operators::UNARY, true)) {
            if (property_exists($data, 'value')) {
                throw new \InvalidArgumentException('Unexpected value for '.$op);
            }

            return Condition::compare($data->field, $op);
        }
        if (!property_exists($data, 'value')) {
            throw new \InvalidArgumentException('Missing value for '.$op);
        }
        $operand = in_array($op, Operators::QUANTIFIERS, true) ? self::condition($data->value) : self::value($data->value);

        return Condition::compare($data->field, $op, $operand);
    }

    /**
     * @param list<mixed> $values
     * @return non-empty-list<Action>
     */
    private static function actions(array $values): array
    {
        if (!$values) {
            throw new \InvalidArgumentException('Expected at least one action.');
        }
        $actions = [];
        foreach ($values as $item) {
            self::shape($item, ['type' => 'string'], ['parameters' => 'stdClass', 'bindings' => 'stdClass']);
            $parameters = [];
            foreach ($item->parameters ?? [] as $key => $value) {
                $parameters[$key] = self::value($value);
            }
            if (isset($item->bindings) && !(array) $item->bindings) {
                throw new \InvalidArgumentException('Empty action bindings.');
            }
            foreach ($item->bindings ?? [] as $key => $binding) {
                if (array_key_exists($key, $parameters)) {
                    throw new \InvalidArgumentException('Duplicate parameter: '.$key);
                }
                $parameters[$key] = self::expression($binding);
            }
            $actions[] = Action::create($item->type, $parameters);
        }

        return $actions;
    }

    private static function expression(mixed $data): FieldRef|Expression
    {
        if (isset($data->field)) {
            self::shape($data, ['field' => 'string']);

            return FieldRef::of($data->field);
        }
        if ('at' === ($data->op ?? null)) {
            self::shape($data, ['op' => 'string']);

            return Expression::at();
        }
        self::shape($data, ['op' => 'string', 'left' => 'mixed', 'right' => 'mixed']);
        $a = $data->left instanceof \stdClass ? self::expression($data->left) : $data->left;
        $b = $data->right instanceof \stdClass ? self::expression($data->right) : $data->right;
        try {
            return match ($data->op) {
                'add' => Expression::add($a, $b),
                'subtract' => Expression::subtract($a, $b),
                'multiply' => Expression::multiply($a, $b),
                'divide' => Expression::divide($a, $b),
                'add_seconds' => Expression::addSeconds($a, $b),
                'seconds_between' => Expression::secondsBetween($a, $b),
                default => throw new \InvalidArgumentException('Unknown expression: '.$data->op),
            };
        } catch (\TypeError $error) {
            throw new \InvalidArgumentException('Invalid arguments for '.$data->op, previous: $error);
        }
    }

    private static function value(mixed $data): mixed
    {
        if ($data instanceof \stdClass) {
            $data = (array) $data;
            if (!$data || array_any(array_keys($data), static fn (int|string $key): bool => is_int($key))) {
                throw new \InvalidArgumentException('Nested maps must have at least one entry and string keys.');
            }
        }

        return is_array($data) ? array_map(self::value(...), $data) : $data;
    }

    /**
     * @param array<string, string> $required
     * @param array<string, string> $optional
     */
    private static function shape(mixed $data, array $required, array $optional = []): void
    {
        if (!$data instanceof \stdClass) {
            throw new \InvalidArgumentException('Expected a JSON object.');
        }
        $types = $required + $optional;
        foreach (get_object_vars($data) as $key => $value) {
            if (!isset($types[$key]) || ('mixed' !== $types[$key] && get_debug_type($value) !== $types[$key])) {
                throw new \InvalidArgumentException('Unknown property or invalid type: '.$key);
            }
        }
        foreach ($required as $key => $_) {
            if (!property_exists($data, $key)) {
                throw new \InvalidArgumentException('Missing property: '.$key);
            }
        }
    }

    /** @return array<string, mixed> */
    private static function encodeRule(Rule $rule): array
    {
        return array_filter([
            'id' => $rule->id, 'name' => $rule->name, 'priority' => $rule->priority,
            'enabled' => $rule->enabled ? null : false, 'exclusiveGroup' => $rule->exclusiveGroup,
            'from' => $rule->from, 'until' => $rule->until,
            'conditions' => self::encodeCondition($rule->condition()),
            'actions' => $rule->actions,
        ], static fn (mixed $v): bool => null !== $v);
    }

    /** @return array<string, mixed> */
    private static function encodeCondition(Condition $c): array
    {
        if (null === $c->field) {
            return [$c->operator => 'not' === $c->operator
                ? self::encodeCondition($c->children[0]) : array_map(self::encodeCondition(...), $c->children)];
        }
        $result = ['field' => $c->field, 'operator' => $c->operator];
        if ($c->value instanceof FieldRef || $c->value instanceof Expression) {
            $result['expression'] = $c->value;
        } elseif (!in_array($c->operator, Operators::UNARY, true)) {
            $result['value'] = $c->value instanceof Condition ? self::encodeCondition($c->value) : $c->value;
        }

        return $result;
    }
}
