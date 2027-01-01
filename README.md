# PBRe · PHP Business Rules Engine

[![CI](https://github.com/andreybolonin/pbre/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/andreybolonin/pbre/actions/workflows/ci.yml)
[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777bb4)](https://www.php.net/)
[![License MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/andreybolonin/pbre)](https://packagist.org/packages/andreybolonin/pbre)

Evaluate rules from PHP or JSON, explain decisions and compare two versions on historical inputs. Requires PHP 8.4 or newer in the 8.x series. No runtime Composer dependencies.

## Install

```sh
composer require andreybolonin/pbre:^0.4
```

Load your application's Composer autoloader before running the snippets below. See the [changelog](CHANGELOG.md) for release notes.

PBRe 0.4 adds [typed input and action schemas, field references and expressions](docs/expressions.md). Run `php examples/policies.php` from the repository root to try purchase limits, planning windows, tool wear and repair deadlines.

For Symfony 7.4 and 8.x, register the optional [Symfony bundle](docs/symfony.md) to use autowiring, console commands, Messenger and the profiler.

## Run locally

From the repository root, install development dependencies and run the checkout example.

```sh
composer install
php examples/run.php
php examples/versions.php
composer test
composer analyse
php benchmarks/run.php
```

The [example](examples/run.php) combines a [discount rule in JSON](examples/discount.json) with an approval rule in PHP. It prints an explanation and compares two policies. One of the two orders changes its decision.

Other runnable examples cover [customer segmentation](examples/segments.php) and [approval windows](examples/approval.php). See the [benchmark guide](benchmarks/README.md) to compare rule evaluation with and without tracing.

## Evaluate a rule

```php
use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;

$engine = new RuleEngine(
    fields: ['order.total', 'customer.new'],
    actions: ['require_approval', 'manual_check'],
    sensitive: ['order.total'],
);

$approval = Rule::create('approval')
    ->when(Condition::all(
        Condition::field('order.total')->greaterThan(100_000),
        Condition::field('customer.new')->isTrue(),
    ))
    ->then(Action::create('require_approval', ['team' => 'sales']));

$input = ['order' => ['total' => 125_000], 'customer' => ['new' => true]];
$decision = $engine->evaluate($approval, $input, trace: true);

echo $decision->explain();
$actions = $decision->actions();
```

Builders return copies. `when()` replaces the condition and `then()` appends actions. Use nested arrays for paths. An object implementing `Pbre\ContextProvider` can expose selected fields through `toRuleContext(): array` at the root or inside a path. Arbitrary getters and method names are never resolved from JSON.

The engine evaluates an input snapshot. It never dispatches actions. Processing an action does not trigger other rules in this version.

## Rule sets

```php
use Pbre\RuleSet;
use Pbre\Strategy;

$policy = RuleSet::create('orders')
    ->strategy(Strategy::HighestPriority)
    ->add($approval->priority(50))
    ->fallback(Action::create('manual_check'));
```

Fallback actions follow the same allowlist as ordinary actions. Missing fields or a numeric string in place of a number can produce a non-match. Choose a fallback that is safe with incomplete data. In 0.4, use a [context schema](docs/expressions.md) to reject malformed input before evaluation.

| Strategy | Matching order | Result |
| --- | --- | --- |
| `AllMatches` (default) | Highest priority first | All eligible matches |
| `FirstMatch` | Declaration order | First eligible match |
| `HighestPriority` | Highest priority first | First eligible match |
| `Unique` | Highest priority first | Throws `AmbiguousDecision` on a second eligible match |
| `Collect` | Declaration order | All eligible matches |

Equal priorities preserve declaration order. The first matching member of an `exclusiveGroup('pricing')` suppresses later members of that group. Disabled rules are skipped. When no rule matches, fallback actions are returned and `matched()` stays false. Actions appear in match order, including duplicates.

Use `validDuring('2026-01-01', '2027-01-01')` for an inclusive start and exclusive end. Either bound may be null. Supply `at: new DateTimeImmutable('2026-03-01T00:00:00Z')` for time-dependent evaluation and simulation. The engine never silently uses the wall clock for these rules.

## Conditions and operators

Compose `Condition::all(...)`, `Condition::any(...)` and `Condition::not(...)`. On a field, use the fluent methods in [Field](src/Field.php) or `Condition::field('price')->test('gte', 100)`.

| Group | JSON operators | Semantics |
| --- | --- | --- |
| Equality | `eq`, `neq` | Strict PHP equality, including operand types and array order |
| Numbers | `gt`, `gte`, `lt`, `lte`, `between`, `not_between` | Finite numbers, inclusive range endpoints. Numeric strings do not match. |
| Presence | `exists`, `missing`, `is_null`, `is_true`, `is_false` | No operand. Only `missing` matches an absent path. A present null value exists. |
| Membership | `in`, `not_in`, `intersects` | List operand, strict comparisons |
| Text | `starts_with`, `ends_with`, `contains` | Case sensitive. `contains` also checks strict membership in an input array. |
| Time | `before`, `after`, `between_dates` | UTC calendar date or ISO timestamp with time zone. Input may also be a `DateTimeInterface`. Ranges include both ends. Invalid dates throw. |
| Arrays | `count`, `some`, `every`, `none` | Exact length or predicate over list items. On an empty list, `every` and `none` are true and `some` is false. |

```php
$bulkOrder = Condition::field('items')->some(
    Condition::field('quantity')->greaterThan(10),
);
```

For this expression, allow both `items` and `items.quantity`. Use the field `value` for scalar items. To add an operator, implement `Pbre\OperatorInterface::evaluate(mixed $value, mixed $operand): bool` and call `$engine->registerOperator('custom_name', $operator)` before loading definitions. Built-ins cannot be overwritten. Keep custom operators and context providers pure, since diagnostics and simulation may call them more often.

## JSON v1

```php
$json = $engine->toJson($approval);
$copy = $engine->fromJson($json);
$engine->validate($copy);
```

The [schema](schema/rules-v1.json) describes the wire format. `schemaVersion` identifies the format. A rule set carries it once at the root. `fromJson()` accepts either a rule or a set. Import, export and evaluation also check operator registration, date and range semantics, field and action allowlists, duplicate IDs and configured limits. Invalid syntax raises `JsonException`. Invalid definitions raise `InvalidArgumentException`.

* The default maximum condition depth is 32 (configurable from 1 to 64) and `maxConditions` is 10,000 across all rules, including groups. Limit incoming document size separately before decoding.
* Use string keys for maps and lists for sequences. Nested empty maps and numeric object keys are unsupported. Store large identifiers as strings and money in integer minor units within the platform integer range.
* JSON integer literals outside the PHP integer range load as exact decimal strings and export as quoted strings. Pass matching IDs as strings in your input. Numeric operators such as `gt` reject these operands. Decimal and exponent literals follow PHP floating-point semantics.
* An omitted allowlist accepts all names. An empty list denies all names. Set explicit allowlists for user-authored rules. Validate action parameters before execution. In 0.4, an optional `ActionSchema` checks both templates and resolved plans.

## Explain and execute

`trace: true` captures a per-rule tree with actual values, expected operands and skipped branches. Normal evaluation short-circuits logical groups and list predicates. `diagnostic: true` also evaluates remaining conditions in a visited rule. It preserves rule selection. Use `trace()`, `failedConditions()`, `skippedConditions()`, `executionTime()` (milliseconds), `toArray()` or `json_encode($decision)`. With tracing disabled, `explain()` reports only the outcome.

Sensitive paths redact actual and expected values in the trace, including parent and child paths. Action parameters and rule definitions are separate data and must be handled accordingly.

```php
$executor = new Pbre\ActionExecutor();
$executor->register('require_approval', static function (Action $action): void {
    // Validate the team and request approval through your application.
});
$executor->execute($decision);
```

The executor checks that all handlers exist before the first call. The application owns transactions, error recovery and idempotency if a handler fails during execution.

## Test and simulate

```php
use Pbre\Testing\RuleTester;
use Pbre\Testing\Simulator;

RuleTester::for($approval, $engine)
    ->withContext($input)
    ->assertMatched('approval')
    ->assertAction('require_approval', ['team' => 'sales']);

$candidate = $approval->when(Condition::all(
    Condition::field('order.total')->greaterThan(150_000),
    Condition::field('customer.new')->isTrue(),
));

$report = (new Simulator($engine))->compare($approval, $candidate, [$input]);
echo $report->changed; // 1
```

`RuleTester` uses PHPUnit assertions. `Simulator` and `evaluateBatch()` work without PHPUnit. Both accept generators. Batch results preserve input keys. Simulation reads each record once and evaluates both definitions. The report counts changes to ordered rule IDs or action plans, changes to actions alone (`changedActions`), and rule hits for each version. `uncovered()` lists candidate IDs with zero matches. Supply `onChange: function ($key, $before, $after) { ... }` to inspect changed rows without accumulating the dataset.

## Publish and audit rules

A repository stores either a single rule or a complete rule set under its ID. Drafts remain private to the editing API until you publish them. Publishing a set changes all its members in one write.

```php
use Pbre\RuleRepository;
use Pbre\Storage\InMemoryStore;

$repository = new RuleRepository(new InMemoryStore(), $engine);
$draft = $repository->save($approval, expectedRevision: 0, actor: 'editor', reason: 'Initial threshold');
$release = $repository->publish('approval', $draft->revision, 'reviewer', 'Approved');
$result = $repository->evaluate('approval', $input);
echo $result->version; // 1
echo $result->decision->explain();
```

Use `checkout()` to read the definition and its revision together. Pass that exact revision back on every mutation. Handle `RevisionConflict` by reviewing the latest changes. The [runnable example](examples/versions.php) covers editing, publication, diff, rollback and replay.

See the [storage guide](docs/storage.md) for local JSON files, the optional Doctrine DBAL 4.3+ adapter, publication history and execution log retention. The v1 rule format is unchanged. Upgrading from 0.1 requires no schema migration for existing rule definitions.

## License

[MIT](LICENSE)
