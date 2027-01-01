<?php

declare(strict_types=1);

use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;

require dirname(__DIR__).'/vendor/autoload.php';

$approval = Rule::create('quarter_end')
    ->validDuring('2026-12-01', '2027-01-01')
    ->when(Condition::field('lines')->some(Condition::field('cost')->greaterThan(50000)))
    ->then(Action::create('request_approval', ['team' => 'finance']));

$engine = new RuleEngine(fields: ['lines', 'lines.cost'], actions: ['request_approval'], sensitive: ['lines.cost']);
$input = ['lines' => [['cost' => 300], ['cost' => 60000]]];
foreach (['2026-12-31T23:59:59Z', '2027-01-01T00:00:00Z'] as $timestamp) {
    $decision = $engine->evaluate($approval, $input, trace: true, at: new DateTimeImmutable($timestamp));
    echo $timestamp, PHP_EOL, $decision->explain(), PHP_EOL;
}
