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
use Pbre\Testing\RuleTester;
use Pbre\Testing\Simulator;
use PHPUnit\Framework\TestCase;

final class ScenarioTest extends TestCase
{
    public function testPricingFromJson(): void
    {
        $engine = new RuleEngine(fields: ['order.total', 'customer.country', 'customer.vip', 'customer.level'], actions: ['apply_discount']);
        $json = file_get_contents(__DIR__.'/../examples/discount.json');
        $rule = $engine->fromJson($json);
        $encoded = $engine->toJson($rule);
        self::assertJsonStringEqualsJsonString($json, $encoded);
        self::assertTrue((new Validator())->validate(json_decode($encoded), json_decode(file_get_contents(__DIR__.'/../schema/rules-v1.json')))->isValid());

        $result = $engine->evaluate($rule, [
            'order' => ['total' => 150000],
            'customer' => ['country' => 'DE', 'vip' => true, 'level' => 'silver'],
        ], trace: true);
        self::assertSame(['corporate_discount'], $result->matchedRules());
        self::assertEquals([Action::create('apply_discount', ['percent' => 15])], $result->actions());
        self::assertCount(1, $result->skippedConditions());
    }

    public function testApproval(): void
    {
        $rule = Rule::create('approval')->when(Condition::all(
            Condition::field('order.total')->greaterThan(100000),
            Condition::field('customer.new')->equals(true),
        ))->then(Action::create('require_approval'));
        RuleTester::for($rule)
            ->withContext(['order' => ['total' => 100001], 'customer' => ['new' => true]])
            ->assertMatched()->assertAction('require_approval');
        RuleTester::for($rule)
            ->withContext(['order' => ['total' => 100000], 'customer' => ['new' => true]])
            ->assertNotMatched();
    }

    public function testSegmentSimulation(): void
    {
        $vip = Rule::create('vip')->when(Condition::field('spent')->greaterThan(100))
            ->then(Action::create('segment', ['name' => 'vip']));
        $set = RuleSet::create('segments')->strategy(Strategy::FirstMatch)
            ->fallback(Action::create('segment', ['name' => 'regular']));
        $report = (new Simulator(new RuleEngine()))->compare(
            previous: $set->add($vip),
            candidate: $set->add($vip->when(Condition::field('spent')->greaterThan(50))),
            dataset: (static function () {
                yield ['spent' => 20];
                yield ['spent' => 75];
                yield ['spent' => 200];
            })(),
        );
        self::assertSame(3, $report->total);
        self::assertSame(1, $report->changed);
        self::assertSame(['vip' => 1], $report->previousHits);
        self::assertSame(['vip' => 2], $report->candidateHits);
    }
}
