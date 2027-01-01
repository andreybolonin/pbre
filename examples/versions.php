<?php

declare(strict_types=1);

use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleRepository;
use Pbre\RuleSet;
use Pbre\Storage\InMemoryStore;

require dirname(__DIR__).'/vendor/autoload.php';

function pricing(int $percent): RuleSet
{
    $discount = Rule::create('loyalty')
        ->when(Condition::field('customer.vip')->isTrue())
        ->then(Action::create('discount', ['percent' => $percent]));

    return RuleSet::create('pricing')->add($discount);
}

$repo = new RuleRepository(new InMemoryStore());
$input = ['customer' => ['vip' => true]];

$draft = $repo->save(pricing(10), 0, 'alex', 'Initial discount');
$repo->publish('pricing', $draft->revision, 'sam', 'Approved');
$original = $repo->evaluate('pricing', $input);

$checkout = $repo->checkout('pricing');
$draft = $repo->save(pricing(15), $checkout->revision, 'alex', 'Holiday offer');
printf("During editing, customers see v%d\n", $repo->evaluate('pricing', $input)->version);

$release = $repo->publish('pricing', $draft->revision, 'sam', 'Start campaign');
echo json_encode($repo->diff('pricing', 1, 2), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;

$repo->rollback('pricing', $original->version, $release->revision, 'sam', 'Campaign ended');
$replay = $repo->evaluate('pricing', $input, version: $original->version, at: $original->at);
printf("Active v%d, replayed v%d\n", $repo->evaluate('pricing', $input)->version, $replay->version);

foreach ($repo->history('pricing') as $entry) {
    printf("r%d %s by %s (%s)\n", $entry->revision, $entry->change->value, $entry->actor, $entry->reason);
}
