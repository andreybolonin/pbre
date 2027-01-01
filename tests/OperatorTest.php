<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Pbre\Action;
use Pbre\Condition;
use Pbre\ContextProvider;
use Pbre\OperatorInterface;
use Pbre\Rule;
use Pbre\RuleEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OperatorTest extends TestCase
{
    public static function examples(): iterable
    {
        yield 'strict equality' => ['eq', 4, '4', false];
        yield 'strict inequality' => ['neq', '4', 4, true];
        yield 'explicit null' => ['eq', null, null, true];
        yield 'zero' => ['gt', 0, 0, false];
        yield 'numeric string' => ['gt', 0, '5', false];
        yield 'fraction' => ['gte', 2.5, 2.5, true];
        yield 'negative' => ['lt', 0, -1, true];
        yield 'inclusive' => ['lte', 1, 1, true];
        yield 'strict membership' => ['in', ['2'], 2, false];
        yield 'empty exclusion list' => ['not_in', [], false, true];
        yield 'string contains' => ['contains', 'ed', 'red', true];
        yield 'array contains' => ['contains', 2, ['2'], false];
        yield 'intersection' => ['intersects', [3, 5], [2, 3], true];
        yield 'strict intersection' => ['intersects', [3], ['3'], false];
        yield 'prefix' => ['starts_with', 'ки', 'кино', true];
        yield 'suffix' => ['ends_with', 'HD', 'hd', false];
        yield 'range edges inclusive' => ['between', [0, 2], 2, true];
        yield 'outside range' => ['not_between', [0, 2], -1, true];
        yield 'null is present' => ['exists', null, null, true];
        yield 'null not missing' => ['missing', null, null, false];
        yield 'null is null' => ['is_null', null, null, true];
        yield 'true' => ['is_true', null, 1, false];
        yield 'false' => ['is_false', null, false, true];
        yield 'before' => ['before', '2025-01-01', '2025-01-01T01:00:00+02:00', true];
        yield 'after' => ['after', '2025-01-01', new \DateTimeImmutable('2025-02-01'), true];
        yield 'dates' => ['between_dates', ['2024-01-01', '2024-02-29'], '2024-02-29', true];
        yield 'cardinality' => ['count', 2, [0, 1], true];
        yield 'some' => ['some', Condition::field('qty')->greaterThan(1), [['qty' => 1], ['qty' => 2]], true];
        yield 'every' => ['every', Condition::field('value')->equals(1), [1, 2, 1], false];
        yield 'none' => ['none', Condition::field('value')->equals(1), [2, 2], true];
        yield 'vacuous truth' => ['every', Condition::field('x')->exists(), [], true];
        yield 'empty list' => ['some', Condition::field('x')->exists(), [], false];
    }

    #[DataProvider('examples')]
    public function testOperator(string $op, mixed $operand, mixed $actual, bool $expected): void
    {
        $engine = new RuleEngine();
        $rule = Rule::create('rule')->when(Condition::field('x')->test($op, $operand))->then(Action::create('yes'));
        $decoded = $engine->fromJson($engine->toJson($rule));
        foreach ([$rule, $decoded] as $definition) {
            self::assertSame($expected, $engine->evaluate($definition, ['x' => $actual])->matched());
            self::assertSame($expected, $engine->evaluate($definition, ['x' => $actual], diagnostic: true)->matched());
        }
    }

    public function testMissingValuesOnlyMatchMissing(): void
    {
        $engine = new RuleEngine();
        foreach (['missing', 'exists', 'neq', 'eq', 'is_null'] as $op) {
            $rule = Rule::create('missing')->when(Condition::field('customer.vip')->test($op))->then(Action::create('yes'));
            self::assertSame('missing' === $op, $engine->evaluate($rule, ['customer' => null])->matched());
        }
    }

    public function testCustomOperatorAndDto(): void
    {
        $dto = new class implements ContextProvider {
            public function toRuleContext(): array
            {
                return ['amount' => 6];
            }
        };
        $engine = new RuleEngine();
        $operator = new class implements OperatorInterface {
            public function evaluate(mixed $value, mixed $operand): bool
            {
                return 0 === $value % $operand;
            }
        };
        $engine->registerOperator('multiple_of', $operator);
        $rule = Rule::create('rule')->when(Condition::not(
            Condition::field('order.amount')->test('multiple_of', 5)
        ))->then(Action::create('yes'));
        self::assertTrue($engine->evaluate($engine->fromJson($engine->toJson($rule)), ['order' => $dto])->matched());
        $this->expectException(\InvalidArgumentException::class);
        $engine->registerOperator('eq', $operator);
    }
}
