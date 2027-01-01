<?php

declare(strict_types=1);

use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;
use Pbre\Testing\Simulator;

require dirname(__DIR__).'/vendor/autoload.php';

$engine = new RuleEngine(
    fields: ['order.total', 'customer.country', 'customer.vip', 'customer.level', 'customer.new'],
    actions: ['apply_discount', 'require_approval'],
);

$discount = $engine->fromJson(file_get_contents(__DIR__.'/discount.json'));
$approval = Rule::create('approval')->when(Condition::all(
    Condition::field('order.total')->greaterThan(100000),
    Condition::field('customer.new')->isTrue(),
))->then(Action::create('require_approval'));

$current = RuleSet::create('checkout')->add($discount, $approval);
$order = [
    'order' => ['total' => 140000],
    'customer' => ['country' => 'DE', 'level' => 'gold', 'vip' => false, 'new' => true],
];
$result = $engine->evaluate($current, $order, trace: true);
echo $result->explain(), PHP_EOL;
echo json_encode($result->actions(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;

$candidate = RuleSet::create('checkout')->add($discount, $approval->when(
    Condition::field('order.total')->greaterThan(150000),
));
$report = (new Simulator($engine))->compare($current, $candidate, [
    $order,
    ['order' => ['total' => 90000], 'customer' => ['new' => true]],
]);
printf("Changed decisions: %d of %d\n", $report->changed, $report->total);
