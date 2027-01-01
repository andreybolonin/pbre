<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Pbre\Action;
use Pbre\ActionExecutor;
use Pbre\AmbiguousDecision;
use Pbre\Condition;
use Pbre\Decision;
use Pbre\OperatorInterface;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;
use Pbre\Strategy;
use Pbre\Testing\Simulator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExecutionTest extends TestCase
{
    private function rule(string $id, int $priority = 0): Rule
    {
        return Rule::create($id)->priority($priority)->when(Condition::field('active')->isTrue())->then(Action::create($id));
    }

    public static function strategies(): iterable
    {
        yield [Strategy::FirstMatch, ['a']];
        yield [Strategy::HighestPriority, ['b']];
        yield [Strategy::AllMatches, ['b', 'c', 'a']];
        yield [Strategy::Collect, ['a', 'b', 'c']];
    }

    #[DataProvider('strategies')]
    public function testStableOrder(Strategy $strategy, array $expected): void
    {
        $set = RuleSet::create('test')->strategy($strategy)->add($this->rule('a'), $this->rule('b', 8), $this->rule('c', 8));
        $engine = new RuleEngine();
        $decision = $engine->evaluate($set, ['active' => true], trace: true);
        self::assertSame($expected, $decision->matchedRules());
        self::assertSame($expected, array_column($decision->actions(), 'type'));
        self::assertSame($expected, $engine->evaluate($set, ['active' => true])->matchedRules());
        self::assertSame(['a', 'b', 'c'], array_column($set->rules, 'id'));
    }

    public function testUniqueConflict(): void
    {
        $this->expectException(AmbiguousDecision::class);
        (new RuleEngine())->evaluate(RuleSet::create('x')->strategy(Strategy::Unique)
            ->add($this->rule('a'), $this->rule('b')), ['active' => true]);
    }

    public function testExclusionAndFallbackDoNotLeakState(): void
    {
        $set = RuleSet::create('x')->add(
            $this->rule('other')->exclusiveGroup('price'),
            $this->rule('promo', 20)->exclusiveGroup('price')->validDuring('2026-01-01', '2026-02-01'),
            $this->rule('off')->enabled(false),
        )->fallback(Action::create('regular'));
        $engine = new RuleEngine();
        $january = $engine->evaluate($set, ['active' => true], true, at: new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        self::assertSame(['promo'], $january->matchedRules());
        self::assertSame(['exclusive_group', 'disabled'], array_slice(array_column($january->trace(), 'reason'), 1));
        $end = new \DateTimeImmutable('2026-02-01T00:00:00Z');
        self::assertSame(['other'], $engine->evaluate($set, ['active' => true], at: $end)->matchedRules());
        $fallback = $engine->evaluate($set, [], at: $end);
        self::assertFalse($fallback->matched());
        self::assertSame('regular', $fallback->actions()[0]->type);
        self::assertStringContainsString('Fallback', $fallback->explain());
        $this->expectException(\InvalidArgumentException::class);
        $engine->evaluate($set, []);
    }

    public function testTraceAndDiagnostics(): void
    {
        $engine = new RuleEngine(sensitive: ['secret']);
        $counter = new class implements OperatorInterface {
            public int $calls = 0;

            public function evaluate(mixed $value, mixed $operand): bool
            {
                ++$this->calls;

                return false;
            }
        };
        $engine->registerOperator('check', $counter);
        $rule = $this->rule('x')->when(Condition::all(
            Condition::field('secret')->equals('sensitive-expected'),
            Condition::field('number')->test('check'),
        ));
        $input = ['secret' => 'sensitive-actual', 'number' => 42];
        self::assertSame([], $engine->evaluate($rule, $input)->trace());
        $trace = $engine->evaluate($rule, $input, true);
        self::assertSame(0, $counter->calls);
        self::assertCount(1, $trace->skippedConditions());
        self::assertCount(1, $trace->failedConditions());
        self::assertStringNotContainsString('sensitive-', $trace->explain());
        self::assertStringNotContainsString('sensitive-', json_encode($trace, JSON_THROW_ON_ERROR));
        $full = $engine->evaluate($rule, $input, diagnostic: true);
        self::assertSame(1, $counter->calls);
        self::assertFalse($full->matched());
        self::assertCount(2, $full->failedConditions());
        self::assertStringContainsString('actual=42', $full->explain());
        self::assertGreaterThanOrEqual(0, $full->executionTime());
    }

    public function testActionsOnlyRunOnExplicitDispatch(): void
    {
        $calls = [];
        $executor = new ActionExecutor();
        $handler = static function (Action $action) use (&$calls): void {
            $calls[] = $action->type;
        };
        $executor->register('tag', $handler);
        $decision = (new RuleEngine())->evaluate($this->rule('tag')->then(Action::create('email')), ['active' => true]);
        self::assertSame([], $calls);
        try {
            $executor->execute($decision);
            self::fail('Unregistered action accepted.');
        } catch (\LogicException) {
            self::assertSame([], $calls);
        }
        $executor->register('email', $handler);
        $executor->execute($decision);
        self::assertSame(['tag', 'email'], $calls);
    }

    public function testSimulationCatchesParameterChangesAndUncoveredRules(): void
    {
        $rule = $this->rule('x');
        $new = $rule->then(Action::create('amount', ['n' => '1']));
        $old = $rule->then(Action::create('amount', ['n' => 1]));
        $set = RuleSet::create('test')->add($this->rule('never')->enabled(false));
        $changed = [];
        $report = (new Simulator())->compare($set->add($old), $set->add($new), ['abc' => ['active' => true], 'def' => []],
            onChange: static function (string $key, Decision $a, Decision $b) use (&$changed): void {
                $changed[] = $key;
                self::assertSame($a->matchedRules(), $b->matchedRules());
            });
        self::assertSame(['abc'], $changed);
        self::assertSame(1, $report->changedActions);
        self::assertSame(['never'], $report->uncovered());
        $batch = (new RuleEngine())->evaluateBatch($new, ['abc' => ['active' => true], 'def' => []]);
        self::assertSame(['abc' => true, 'def' => false], array_map(static fn ($d) => $d->matched(), iterator_to_array($batch)));
    }
}
