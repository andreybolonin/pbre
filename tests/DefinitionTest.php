<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Opis\JsonSchema\Validator;
use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;
use Pbre\Strategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DefinitionTest extends TestCase
{
    private const string JSON = '{"schemaVersion":1,"id":"rule","conditions":{"field":"price","operator":"gt","value":10},"actions":[{"type":"discount"}]}';

    public static function invalidDocuments(): iterable
    {
        foreach ([
            'unsupported version' => ['"schemaVersion":1', '"schemaVersion":2'],
            'missing version' => ['"schemaVersion":1,', ''],
            'unexpected property' => ['"id"', '"active":true,"id"'],
            'group with leaf' => ['"field"', '"any":[],"field"'],
            'not an object' => ['"field":"price","operator":"gt","value":10', '"not":[]'],
            'empty group' => ['"field":"price","operator":"gt","value":10', '"all":[]'],
            'missing value' => [',"value":10', ''],
            'wrong type' => ['"value":10', '"value":"10"'],
            'unary operand' => ['"gt"', '"exists"'],
            'invalid range' => ['"gt","value":10', '"between","value":[1]'],
            'count is negative' => ['"gt","value":10', '"count","value":-1'],
            'bad path' => ['"price"', '"item..price"'],
            'no actions' => ['{"type":"discount"}', ''],
            'array as parameters' => ['"discount"', '"discount","parameters":[]'],
            'bad quantifier' => ['"gt"', '"every"'],
            'action as list' => ['{"type":"discount"}', '[]'],
        ] as $case => [$from, $to]) {
            yield $case => [str_replace($from, $to, self::JSON)];
        }
    }

    #[DataProvider('invalidDocuments')]
    public function testMalformedDefinitionIsRejectedBySchemaAndEngine(string $json): void
    {
        $schema = json_decode(file_get_contents(__DIR__.'/../schema/rules-v1.json'));
        self::assertFalse((new Validator())->validate(json_decode($json), $schema)->isValid());
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine())->fromJson($json);
    }

    public function testBrokenJson(): void
    {
        $this->expectException(\JsonException::class);
        (new RuleEngine())->fromJson('{');
    }

    public function testRuleSetRoundTrip(): void
    {
        $engine = new RuleEngine(fields: ['items', 'items.sku'], actions: ['tag', 'other']);
        $rule = Rule::create('rule')->when(Condition::field('items')->some(
            Condition::not(Condition::field('sku')->missing()),
        ))->then(Action::create('tag', ['nested' => ['flags' => [1.0, null, false]]]))
            ->exclusiveGroup('label')->validDuring('2026-02-01', null);
        $set = RuleSet::create('labels')->strategy(Strategy::Collect)->add(
            $rule,
            Rule::create('off')->enabled(false)->when($rule->condition())->then(Action::create('tag')),
        )->fallback(Action::create('other'));
        $encoded = $engine->toJson($set);
        $schema = json_decode(file_get_contents(__DIR__.'/../schema/rules-v1.json'));
        self::assertTrue((new Validator())->validate(json_decode($encoded), $schema)->isValid());
        $decoded = $engine->fromJson($encoded);
        self::assertSame($encoded, $engine->toJson($decoded));
        $result = $engine->evaluate($decoded, ['items' => [['sku' => null]]], at: new \DateTimeImmutable('2026-03-01'));
        self::assertSame(['rule'], $result->matchedRules());
        self::assertSame([1.0, null, false], $result->actions()[0]->parameters['nested']['flags']);
    }

    public static function invalidDefinitions(): iterable
    {
        $condition = Condition::field('price')->greaterThan(100);
        $rule = Rule::create('r')->when($condition)->then(Action::create('discount'));
        $engine = new RuleEngine();
        yield 'duplicate ID' => [$engine, RuleSet::create('s')->add($rule, $rule)];
        yield 'missing conditions' => [$engine, Rule::create('r')->then(Action::create('x'))];
        yield 'missing actions' => [$engine, Rule::create('r')->when($condition)];
        yield 'unknown operator hidden by shortcut' => [$engine, $rule->when(Condition::any($condition, Condition::field('x')->test('unknown')))];
        yield 'disabled field not allowed' => [new RuleEngine(fields: []), $rule->enabled(false)];
        yield 'nested forbidden field' => [new RuleEngine(fields: ['cart']), $rule->when(Condition::field('cart')->every($condition))];
        yield 'forbidden fallback' => [new RuleEngine(actions: ['discount']), RuleSet::create('s')->add($rule)->fallback(Action::create('other'))];
        yield 'depth' => [new RuleEngine(maxDepth: 1), $rule->when(Condition::not($condition))];
        yield 'total across rules' => [new RuleEngine(maxConditions: 1), RuleSet::create('s')->add($rule, Rule::create('x')->when($condition)->then(Action::create('x')))];
        yield 'range order' => [$engine, $rule->when(Condition::field('price')->between(10, 5))];
        yield 'invalid date' => [$engine, $rule->when(Condition::field('date')->after('2026-02-29'))];
    }

    #[DataProvider('invalidDefinitions')]
    public function testValidationBeforeEvaluation(RuleEngine $engine, Rule|RuleSet $definition): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $engine->evaluate($definition, ['price' => 101]);
    }

    public function testMutableParametersRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Action::create('send', ['object' => new \stdClass()]);
    }
}
