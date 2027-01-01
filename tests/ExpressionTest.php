<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Opis\JsonSchema\Validator;
use Pbre\Action;
use Pbre\Condition;
use Pbre\Expression;
use Pbre\FieldRef;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleRepository;
use Pbre\RuleSet;
use Pbre\Storage\InMemoryStore;
use Pbre\Testing\Simulator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExpressionTest extends TestCase
{
    private function rule(Condition $condition, array $parameters = []): Rule
    {
        return Rule::create('rule')->when($condition)->then(Action::create('notify', $parameters));
    }

    private function schemaAccepts(string $json): bool
    {
        return (new Validator())->validate(json_decode($json), json_decode(file_get_contents(__DIR__.'/../schema/rules-v1.json')))->isValid();
    }

    public function testFieldComparisonMethods(): void
    {
        $engine = new RuleEngine(strict: true);
        $field = Condition::field('used');
        $ctx = ['used' => 80, 'limit' => 80, 'min' => 10];
        foreach ([
            $field->greaterThanField('min'), $field->greaterThanOrEqualField('limit'),
            $field->lessThanOrEqualField('limit'), $field->equalsField('limit'), $field->notEqualsField('min'),
            Condition::field('min')->lessThanField('used'),
        ] as $condition) {
            self::assertTrue($engine->evaluate($this->rule($condition), $ctx)->matched());
        }
    }

    public function testJsonRoundTripAndVersionedSimulation(): void
    {
        $engine = new RuleEngine(sensitive: ['limit']);
        $threshold = Expression::divide(Expression::multiply(FieldRef::of('limit'), 80), 100);
        $rule = $this->rule(Condition::field('used')->greaterThanOrEqual($threshold), [
            'tool' => FieldRef::of('id'), 'remaining' => Expression::subtract(FieldRef::of('limit'), FieldRef::of('used')),
            'metadata' => ['field' => 'id'],
        ]);
        $set = RuleSet::create('tools')->add($rule)->fallback(Action::create('ok', ['tool' => FieldRef::of('id')]));
        $json = $engine->toJson($set);
        self::assertTrue($this->schemaAccepts($json));
        self::assertSame($json, $engine->toJson($engine->fromJson($json)));
        $repo = new RuleRepository(new InMemoryStore(), $engine);
        $repo->save($set, 0, 'editor', 'New limits');
        $repo->publish('tools', 1, 'reviewer', 'Verified');
        $context = ['used' => 900, 'limit' => 1050, 'id' => 45];
        $decision = $repo->evaluate('tools', $context, version: 1, trace: true)->decision;
        self::assertSame(['field' => 'id'], $decision->actions()[0]->parameters['metadata']);
        self::assertSame(150, $decision->actions()[0]->parameters['remaining']);
        self::assertSame(45, $decision->actions()[0]->parameters['tool']);
        self::assertStringNotContainsString('840', $decision->explain());
        self::assertStringContainsString('[redacted]', $decision->explain());
        $fallback = $engine->evaluate($set, ['used' => 2] + $context);
        self::assertSame(['tool' => 45], $fallback->actions()[0]->parameters);
        $simulation = (new Simulator($engine))->compare($set, $repo->find('tools'), [$context]);
        self::assertSame(0, $simulation->changedActions);
    }

    public function testDateTimeReferencesAndDurationsUseAbsoluteTime(): void
    {
        $now = new \DateTimeImmutable('2026-03-29T01:30:00.500000+01:00');
        $end = new \DateTimeImmutable('2026-03-29T03:30:00.500000+02:00');
        $rule = $this->rule(Condition::all(
            Condition::field('start')->beforeField('end'),
            Condition::field('end')->afterField('start'),
            Condition::field('end')->before(Expression::addSeconds(Expression::at(), 3601)),
        ), [
            'start' => FieldRef::of('start'),
            'duration' => Expression::secondsBetween(FieldRef::of('start'), FieldRef::of('end')),
            'due' => Expression::addSeconds(Expression::at(), Expression::multiply(60, 60)),
            'negative' => Expression::secondsBetween('2026-01-02', '2026-01-01'),
        ]);
        $engine = new RuleEngine();
        $json = $engine->toJson($rule);
        self::assertTrue($this->schemaAccepts($json));
        $result = $engine->evaluate($engine->fromJson($json), ['start' => $now, 'end' => $end], at: $now);
        self::assertSame([
            'start' => '2026-03-29T00:30:00.500000Z',
            'duration' => 3600, 'due' => '2026-03-29T01:30:00.500000Z', 'negative' => -86400,
        ], $result->actions()[0]->parameters);
    }

    public function testDurationWindowsAreInclusiveAndPreserveMicroseconds(): void
    {
        $field = Condition::field('scheduled');
        $soon = $this->rule($field->withinNextSeconds(7200));
        $recent = $this->rule($field->withinLastSeconds(7200));
        $overdue = $this->rule($field->olderThanSeconds(7200));
        $engine = new RuleEngine();
        $at = new \DateTimeImmutable('2026-03-01T10:00:00Z');
        $future = ['scheduled' => '2026-03-01T12:00:00Z'];
        $past = ['scheduled' => '2026-03-01T08:00:00Z'];
        self::assertTrue($engine->evaluate($engine->fromJson($engine->toJson($soon)), $future, at: $at)->matched());
        self::assertFalse($engine->evaluate($soon, [], at: $at)->matched());
        self::assertFalse($engine->evaluate($soon, $past, at: $at)->matched());
        self::assertTrue($engine->evaluate($recent, $past, at: $at)->matched());
        self::assertFalse($engine->evaluate($overdue, $past, at: $at)->matched());
        self::assertTrue($engine->evaluate($overdue, $past, at: $at->modify('+1 microsecond'))->matched());
    }

    public function testExistingLiteralMapsStayLiteral(): void
    {
        $legacy = ['op' => 'add', 'left' => 3, 'right' => 2];
        $rule = $this->rule(Condition::field('input')->equals($legacy), ['id' => ['field' => 'secret']]);
        $engine = new RuleEngine(fields: ['input']);
        $json = $engine->toJson($rule);
        self::assertTrue($this->schemaAccepts($json));
        self::assertSame(['field' => 'secret'], $engine->evaluate($engine->fromJson($json), ['input' => $legacy])->actions()[0]->parameters['id']);
    }

    public function testNestedRowReferencesRespectAllowlistAndRedaction(): void
    {
        $rule = $this->rule(Condition::field('items')->some(Condition::field('requested')->greaterThanField('available')));
        $engine = new RuleEngine(fields: ['items', 'items.requested', 'items.available'], sensitive: ['items.available']);
        $d = $engine->evaluate($rule, ['items' => [['requested' => 900, 'available' => 777]]], trace: true);
        self::assertTrue($d->matched());
        self::assertStringNotContainsString('777', json_encode($d->trace()));
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine(fields: ['items', 'items.requested', 'available']))->validate($rule);
    }

    public function testUnknownReferenceHiddenInFallback(): void
    {
        $definition = RuleSet::create('s')->fallback(Action::create('ok', ['amount' => Expression::add(1, FieldRef::of('secret'))]));
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine(fields: []))->validate($definition);
    }

    public function testExpressionBudget(): void
    {
        $rule = $this->rule(Condition::field('used')->greaterThan(Expression::add(FieldRef::of('limit'), 1)));
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine(maxConditions: 2))->validate($rule);
    }

    public static function invalidValues(): iterable
    {
        yield 'missing' => [FieldRef::of('absent')];
        yield 'zero' => [Expression::divide(2, 0)];
        yield 'non-number' => [Expression::add(FieldRef::of('text'), 1)];
        yield 'infinite input' => [Expression::multiply(FieldRef::of('inf'), 0)];
        yield 'integer overflow' => [Expression::add(PHP_INT_MAX, 1)];
        yield 'overflow on division' => [Expression::divide(PHP_INT_MIN, -1)];
        yield 'float overflow' => [Expression::multiply(PHP_FLOAT_MAX, 2)];
        yield 'no clock' => [Expression::at()];
        yield 'invalid date' => [Expression::addSeconds(FieldRef::of('text'), 60)];
        yield 'fractional seconds' => [Expression::addSeconds('2026-04-01', Expression::divide(1, 2))];
        yield 'outside date range' => [Expression::addSeconds('9999-12-31', 86400)];
        yield 'unexpected object' => [FieldRef::of('object')];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidExpressionRejectsWholePlan(Expression|FieldRef $value): void
    {
        $rule = $this->rule(Condition::field('send')->isTrue(), ['value' => $value]);
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine())->evaluate($rule, ['send' => true, 'inf' => INF, 'text' => '3', 'object' => new \stdClass()]);
    }

    public static function malformedJson(): iterable
    {
        yield ['"operator":"gt","value":2,"expression":{"field":"x"}'];
        yield ['"operator":"gt","expression":{"field":"x..y"}'];
        yield ['"operator":"gt","expression":{"op":"unknown"}'];
        yield ['"operator":"gt","expression":{"op":"at","extra":1}'];
        yield ['"operator":"gt","expression":{"op":"add","left":true,"right":1}'];
        yield ['"operator":"some","expression":{"field":"x"}'];
        yield ['"operator":"missing","expression":{"field":"x"}'];
        yield ['"operator":"gt","value":1', ',"bindings":{"id":"foo"}'];
        yield ['"operator":"gt","value":1', ',"bindings":{}'];
    }

    #[DataProvider('malformedJson')]
    public function testMalformedExpressionsFailSchemaAndEngine(string $condition, string $action = ''): void
    {
        $json = '{"schemaVersion":1,"id":"x","conditions":{"field":"a",'.$condition.'},"actions":[{"type":"a"'.$action.'}]}';
        self::assertFalse($this->schemaAccepts($json));
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine())->fromJson($json);
    }

    public function testDateExpressionCannotSupplyArithmeticOperand(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Expression::multiply(Expression::at(), 2);
    }

    public function testInvalidOperandNeverFallsThroughToFallback(): void
    {
        $rule = $this->rule(Condition::field('total')->greaterThanField('limit'));
        $set = RuleSet::create('orders')->add($rule)->fallback(Action::create('fallback'));
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine())->evaluate($set, ['total' => 42, 'limit' => '20']);
    }

    public function testExpressionDepthIsBoundedEvenForUnusedActions(): void
    {
        $expr = Expression::add(1, Expression::multiply(2, FieldRef::of('price')));
        $rule = $this->rule(Condition::field('a')->exists(), ['amount' => $expr])->enabled(false);
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine(maxDepth: 2))->validate($rule);
    }

    public function testBindingCannotOverwriteLiteral(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine())->fromJson('{"schemaVersion":1,"id":"x","conditions":{"field":"a","operator":"exists"},"actions":[{"type":"a","parameters":{"k":1},"bindings":{"k":{"field":"x"}}}]}');
    }
}
