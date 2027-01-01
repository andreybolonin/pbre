<?php

declare(strict_types=1);

use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;

require dirname(__DIR__).'/vendor/autoload.php';

function measure(string $name, int $iterations, Closure $operation): void
{
    for ($i = 0; $i < 10; ++$i) {
        $operation();
    }

    $times = [];
    $peak = 0;
    for ($sample = 0; $sample < 5; ++$sample) {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $base = memory_get_usage();
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            $operation();
        }
        $times[] = (hrtime(true) - $start) / $iterations;
        $peak = max($peak, memory_get_peak_usage() - $base);
    }
    sort($times);
    printf("%-22s %8d %14.2f %12.1f\n", $name, $iterations, $times[2] / 1000, $peak / 1024);
}

$engine = new RuleEngine();
$json = file_get_contents(__DIR__.'/../examples/discount.json');
$discount = $engine->fromJson($json);
$order = ['order' => ['total' => 130000], 'customer' => ['vip' => false, 'country' => 'DE', 'level' => 'gold']];
if (!$engine->evaluate($discount, $order)->matched()) {
    throw new LogicException('Expected the discount to apply.');
}

printf("PHP %s, %s, opcache.enable_cli=%s, jit=%s\n", PHP_VERSION, PHP_OS_FAMILY, ini_get('opcache.enable_cli'), ini_get('opcache.jit'));
printf("%-22s %8s %14s %12s\n", 'Scenario', 'Calls', 'Median us/call', 'Peak KiB');
measure('JSON import', 2000, static fn () => $engine->fromJson($json));
measure('Discount', 5000, static fn () => $engine->evaluate($discount, $order));
measure('Discount with trace', 5000, static fn () => $engine->evaluate($discount, $order, trace: true));

foreach ([10, 100, 1000] as $count) {
    $rules = [];
    for ($i = 1; $i <= $count; ++$i) {
        $rules[] = Rule::create('rule-'.$i)->when(Condition::field('id')->equals($i))->then(Action::create('flag'));
    }
    $set = RuleSet::create('all')->add(...$rules);
    $input = ['id' => $count];
    if (['rule-'.$count] !== $engine->evaluate($set, $input)->matchedRules()) {
        throw new LogicException('Expected exactly one matching rule.');
    }
    measure($count.' rules', intdiv(10000, $count), static fn () => $engine->evaluate($set, $input));
}
