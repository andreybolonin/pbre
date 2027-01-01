<?php

declare(strict_types=1);

namespace Pbre\Testing;

use Pbre\Action;
use Pbre\Context;
use Pbre\ContextProvider;
use Pbre\Decision;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;

final readonly class Simulator
{
    public function __construct(private RuleEngine $engine = new RuleEngine())
    {
    }

    /**
     * @param iterable<array-key, array<array-key, mixed>|Context|ContextProvider> $dataset
     * @param (\Closure(int|string, Decision, Decision): void)|null $onChange
     */
    public function compare(
        Rule|RuleSet $previous,
        Rule|RuleSet $candidate,
        iterable $dataset,
        ?\DateTimeInterface $at = null,
        ?\Closure $onChange = null,
    ): SimulationReport {
        $this->engine->validate($previous);
        $this->engine->validate($candidate);
        $before = self::counts($previous);
        $after = self::counts($candidate);
        $total = $changed = $changedActions = 0;
        foreach ($dataset as $key => $context) {
            ++$total;
            $a = $this->engine->evaluate($previous, $context, at: $at);
            $b = $this->engine->evaluate($candidate, $context, at: $at);
            foreach ($a->matchedRules() as $id) {
                ++$before[$id];
            }
            foreach ($b->matchedRules() as $id) {
                ++$after[$id];
            }
            $different = !self::sameActions($a->actions(), $b->actions());
            if ($different) {
                ++$changedActions;
            }
            if ($different || $a->matchedRules() !== $b->matchedRules()) {
                ++$changed;
                if (null !== $onChange) {
                    $onChange($key, $a, $b);
                }
            }
        }

        return new SimulationReport($total, $changed, $before, $after, $changedActions);
    }

    /** @return array<array-key, int> */
    private static function counts(Rule|RuleSet $definition): array
    {
        return array_fill_keys($definition instanceof Rule ? [$definition->id] : array_column($definition->rules, 'id'), 0);
    }

    /**
     * @param list<Action> $before
     * @param list<Action> $after
     */
    private static function sameActions(array $before, array $after): bool
    {
        if (count($before) !== count($after)) {
            return false;
        }
        foreach ($before as $i => $action) {
            if ($action->type !== $after[$i]->type || $action->parameters !== $after[$i]->parameters) {
                return false;
            }
        }

        return true;
    }
}
