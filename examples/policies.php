<?php

declare(strict_types=1);

use Pbre\Action;
use Pbre\ActionSchema;
use Pbre\Condition;
use Pbre\ContextSchema;
use Pbre\Expression;
use Pbre\FieldRef;
use Pbre\Rule;
use Pbre\RuleEngine;

require __DIR__.'/../vendor/autoload.php';

// ERP amounts are integral minor units in the same currency.
$approval = new RuleEngine(
    contextSchema: new ContextSchema(['order.total' => 'int', 'employee.approval_limit' => 'int', 'order.id' => 'string']),
    actionSchema: new ActionSchema(['review' => ['order' => 'string'], 'manual_check' => []]),
    strict: true,
);
$orders = $approval->fromJson(file_get_contents(__DIR__.'/approval-limit.json'));
$decision = $approval->evaluate($orders, [
    'order' => ['id' => 'PO-48', 'total' => 125_000],
    'employee' => ['approval_limit' => 100_000],
], trace: true);
echo $decision->explain(), "\n";

$engine = new RuleEngine(strict: true);
$at = new DateTimeImmutable('2027-01-01T10:00:00Z');

// APS proposes a freeze. The planner still checks feasibility and existing pins.
$freeze = Rule::create('freeze')
    ->when(Condition::field('operation.start')->withinNextSeconds(7200))
    ->then(Action::create('suggest_freeze', ['operation' => FieldRef::of('operation.id')]));

// TMS compares whole ticks against a capacity derived from the tool's limit.
$warn = Rule::create('resource_warning')
    ->when(Condition::field('used')->greaterThanOrEqual(
        Expression::divide(Expression::multiply(FieldRef::of('limit'), 80), 100),
    ))
    ->then(Action::create('suggest_service', ['remaining' => Expression::subtract(FieldRef::of('limit'), FieldRef::of('used'))]));

// EAM recommends a priority and computes a deadline from the reported event.
$repair = Rule::create('critical_repair')
    ->when(Condition::all(
        Condition::field('line_stopped')->isTrue(),
        Condition::field('backup_available')->isFalse(),
    ))
    ->then(Action::create('suggest_priority', [
        'priority' => 'critical',
        'equipment' => FieldRef::of('equipment.id'),
        'due' => Expression::addSeconds(FieldRef::of('discovered_at'), 15 * 60),
    ]));

foreach ([
    [$freeze, ['operation' => ['start' => '2027-01-01T11:00:00Z', 'id' => 'OP-21']]],
    [$warn, ['used' => 850, 'limit' => 1000]],
    [$repair, ['line_stopped' => true, 'backup_available' => false, 'equipment' => ['id' => 'M-15'], 'discovered_at' => '2027-01-01T09:55:00Z']],
] as [$rule, $facts]) {
    $decision = $engine->evaluate($rule, $facts, at: $at);
    echo $rule->id, ' ', json_encode($decision->actions(), JSON_THROW_ON_ERROR), "\n";
}
