<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Pbre\Action;
use Pbre\ActionExecutor;
use Pbre\ActionSchema;
use Pbre\Condition;
use Pbre\Context;
use Pbre\ContextSchema;
use Pbre\Decision;
use Pbre\FieldRef;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private function approval(): RuleSet
    {
        return RuleSet::create('orders')->add(Rule::create('approval')
            ->when(Condition::field('order.total')->greaterThanField('limit'))
            ->then(Action::create('review', ['team' => FieldRef::of('team')])))
            ->fallback(Action::create('accept'));
    }

    private function engine(): RuleEngine
    {
        return new RuleEngine(
            contextSchema: new ContextSchema([
                'order.total' => 'int',
                'limit' => 'int',
                'team' => ['type' => 'string', 'required' => false],
            ]),
            actionSchema: new ActionSchema([
                'review' => ['team' => ['type' => 'string', 'enum' => ['finance', 'sales']]],
                'accept' => [],
            ]),
            strict: true,
        );
    }

    public static function invalidOrders(): iterable
    {
        yield 'absent' => [[]];
        yield 'null' => [['total' => null]];
        yield 'numeric string' => [['total' => '125000']];
        yield 'float' => [['total' => 125000.0]];
        yield 'boolean' => [['total' => true]];
    }

    #[DataProvider('invalidOrders')]
    public function testInvalidOrderCannotReachFallback(array $order): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('order.total');
        $this->engine()->evaluate($this->approval(), ['order' => $order, 'limit' => 100000]);
    }

    public function testResolveOnlySelectedPlan(): void
    {
        $engine = $this->engine();
        $order = ['order' => ['total' => 100000], 'limit' => 100000];
        self::assertSame('accept', $engine->evaluate($this->approval(), $order)->actions()[0]->type);
        $order['limit'] = 99999;
        self::assertSame(['team' => 'finance'], $engine->evaluate($this->approval(), $order + ['team' => 'finance'])->actions()[0]->parameters);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('review.team');
        $engine->evaluate($this->approval(), $order + ['team' => 'unknown']);
    }

    public function testMissingBindingNeverExecutesFallback(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->engine()->evaluate($this->approval(), ['order' => ['total' => 25], 'limit' => 20]);
    }

    public function testOptionalAndNullableAreIndependent(): void
    {
        $schema = new ContextSchema([
            'id' => ['type' => 'int', 'nullable' => true],
            'note' => ['type' => 'string', 'required' => false],
            'changed' => 'date', 'active' => 'bool', 'price' => 'number', 'items' => 'list',
        ]);
        $valid = ['changed' => '2024-02-29', 'active' => true, 'price' => 1.5, 'items' => []];
        $schema->validate(new Context(['id' => null] + $valid));
        $schema->validate(new Context(['id' => 5, 'note' => ''] + $valid));
        foreach ([$valid, ['id' => null, 'note' => null], ['id' => 3, 'changed' => '2023-02-29'], ['id' => 4, 'price' => INF]] as $bad) {
            try {
                $schema->validate(new Context($bad + $valid));
                self::fail('Expected validation failure');
            } catch (\InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testAllRowsValidatedBeforeShortCircuit(): void
    {
        $engine = new RuleEngine(contextSchema: new ContextSchema([
            'items' => 'list', 'items[].stock' => 'int', 'items[].min' => 'int',
        ]), strict: true);
        $rule = Rule::create('deficit')->when(Condition::field('items')->some(
            Condition::field('stock')->lessThanField('min'),
        ))->then(Action::create('order'));
        $row = ['stock' => 1, 'min' => 2];
        self::assertTrue($engine->evaluate($rule, ['items' => [$row]])->matched());
        $this->expectException(\InvalidArgumentException::class);
        $engine->evaluate($rule, ['items' => [$row, ['stock' => 3]]]);
    }

    public function testStrictModeRejectsUndeclaredReferenceBeforeExecution(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->engine()->validate($this->approval()->fallback(Action::create('review', ['team' => FieldRef::of('other')])));
    }

    public function testStrictModeWithoutSchemaAndLegacyBehaviour(): void
    {
        $rule = Rule::create('r')->when(Condition::field('total')->greaterThan(1))->then(Action::create('review'));
        $set = RuleSet::create('s')->add($rule)->fallback(Action::create('accept'));
        $legacy = new RuleEngine();
        $strict = new RuleEngine(strict: true);
        self::assertTrue($strict->evaluate($rule->when(Condition::field('total')->missing()), [])->matched());
        foreach ([[], ['total' => null], ['total' => '2']] as $input) {
            self::assertSame('accept', $legacy->evaluate($set, $input)->actions()[0]->type);
            try {
                $strict->evaluate($set, $input);
                self::fail('Expected strict validation failure');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('total', $error->getMessage());
            }
        }
    }

    public static function invalidActions(): iterable
    {
        yield [Action::create('unlisted')];
        yield [Action::create('accept', ['extra' => 1])];
        yield [Action::create('review')];
        yield [Action::create('review', ['team' => false])];
        yield [Action::create('review', ['team' => 'unlisted'])];
    }

    #[DataProvider('invalidActions')]
    public function testCheckFallbackAtDefinitionTime(Action $action): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->engine()->validate(RuleSet::create('s')->fallback($action));
    }

    public function testExecutorChecksWholeDecisionBeforeFirstHandler(): void
    {
        $executor = new ActionExecutor(new ActionSchema(['review' => ['id' => 'int']]));
        $executor->register('review', static fn () => self::fail('Unexpected execution'));
        $this->expectException(\InvalidArgumentException::class);
        $executor->execute(new Decision([], [Action::create('review', ['id' => 1]), Action::create('review', ['id' => '1'])], [], 0.0));
    }

    public static function malformedSpecs(): iterable
    {
        yield ['numeric'];
        yield [['type' => 'int', 'nullable' => 1]];
        yield [['type' => 'bool', 'required' => null]];
        yield [['type' => 'number', 'enum' => ['10']]];
        yield [['type' => 'string', 'enum' => []]];
        yield [['type' => 'list', 'unknown' => true]];
    }

    #[DataProvider('malformedSpecs')]
    public function testMalformedSchema(mixed $spec): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ContextSchema(['x' => $spec]);
    }
}
