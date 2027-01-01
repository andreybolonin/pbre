<?php

declare(strict_types=1);

use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;
use Pbre\Strategy;

require dirname(__DIR__).'/vendor/autoload.php';

$segments = RuleSet::create('customers')->strategy(Strategy::HighestPriority)
    ->add(
        Rule::create('returning')->when(Condition::field('orders')->greaterThan(1))
            ->then(Action::create('segment', ['name' => 'returning'])),
        Rule::create('vip')->priority(10)->when(Condition::field('spent')->greaterThanOrEqual(100000))
            ->then(Action::create('segment', ['name' => 'vip'])),
    )
    ->fallback(Action::create('segment', ['name' => 'new']));

$customers = [
    'A' => ['orders' => 1, 'spent' => 500],
    'B' => ['orders' => 2, 'spent' => 2000],
    'C' => ['orders' => 3, 'spent' => 100000],
];

foreach ((new RuleEngine())->evaluateBatch($segments, $customers) as $id => $decision) {
    printf("%s → %s\n", $id, $decision->actions()[0]->parameters['name']);
}
