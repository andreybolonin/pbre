# Symfony integration

PBRe includes an optional bundle for Symfony FrameworkBundle 7.4 and 8.x on PHP 8.4+. Install PBRe in your Symfony application.

```sh
composer require andreybolonin/pbre:^0.4
```

Register the bundle in your application's `config/bundles.php` array.

```php
Pbre\Bridge\Symfony\PbreBundle::class => ['all' => true],
```

You can now inject `Pbre\RuleEngine`, `Pbre\RuleRepositoryInterface`, `Pbre\Storage\RevisionStore` and `Pbre\ActionExecutor`. The default store lives in the service container. Use persistent storage to share publications across requests and commands.

## Approval policies

For a single host, create a writable directory at `var/rules` outside the public directory and use this configuration in `config/packages/pbre.yaml`.

```yaml
pbre:
    fields: ['order.total', 'customer.new']
    actions: ['require_approval']
    sensitive: ['order.total']
    max_depth: 32
    max_conditions: 10000
    storage:
        driver: json
        directory: '%kernel.project_dir%/var/rules'
```

Omit an allowlist to allow all fields or action types. An explicit empty list allows none. Sensitive paths are redacted in traces. Keep rule IDs free of confidential information.

In a controller or service, inject the engine and executor and pass in the facts for one order.

```php
use Pbre\{Action, ActionExecutor, Condition, Decision, Rule, RuleEngine};

function reviewOrder(RuleEngine $engine, ActionExecutor $executor, array $facts): Decision
{
    $rule = Rule::create('approval')
        ->when(Condition::all(
            Condition::field('order.total')->greaterThan(100_000),
            Condition::field('customer.new')->isTrue(),
        ))
        ->then(Action::create('require_approval'));

    $decision = $engine->evaluate($rule, $facts, trace: true);
    $executor->execute($decision);

    return $decision;
}
```

For a preview, omit the call to `execute()`. To execute actions, register handlers as autoconfigured services. The following example logs an approval request.

```php
namespace App\Rules;

use Pbre\Action;
use Pbre\Bridge\Symfony\AsRuleAction;
use Psr\Log\LoggerInterface;

#[AsRuleAction('require_approval')]
final readonly class RequestApproval
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(Action $action): void
    {
        $this->logger->info('Order requires manual approval.');
    }
}
```

For custom conditions, implement `Pbre\OperatorInterface` and add `#[Pbre\Bridge\Symfony\AsRuleOperator('my_operator')]` using the fully qualified class name or an import. With manual configuration, use the `pbre.operator` and `pbre.action` service tags with a `name` attribute. Register each name once.

## Typed policies in 0.4

PBRe 0.4 supports [typed schemas and expressions](expressions.md). For the approval example above, the following configuration adds input and action validation.

```yaml
pbre:
    strict: true
    context_schema:
        order.total: int
        customer.new: bool
    action_schema:
        require_approval: {}
```

The schema applies to every evaluation on the configured engine, including the console and repository. Use a separate engine per input contract if your application evaluates unrelated kinds of facts. Each action needs an entry, including fallback and Messenger actions. A parameterless action has an empty map. The executor checks the whole plan before its first handler.

## Messenger

With Symfony Messenger installed, you can route selected action types to the bus. Remove the local handler for any type routed this way.

```yaml
pbre:
    messenger_actions: ['require_approval']
    messenger_bus: messenger.default_bus
```

The executor dispatches a `Pbre\Action` message for each selected action. Configure Messenger routing and a message handler for that class. The handler can use `$action->type` to distinguish actions. A transport is required for asynchronous delivery. Evaluation and the explain command never dispatch actions.

## Storage and caching

* `memory` is the default. It lasts as long as the service instance.
* `json` requires an existing directory on a local filesystem with locking and atomic renames.
* `dbal` requires Doctrine DBAL 4.3+ and a connection service. The default service ID is `doctrine.dbal.default_connection`. Override it with `storage.connection`. Create the table once as described in the [storage guide](storage.md).
* `service` uses the `RevisionStore` service ID specified by `storage.service`.

With persistent storage, set `pbre.cache_pool` to a PSR-6 pool service ID to cache lookups by published version. Drafts, current versions, misses and history always go to storage. The DBAL driver bypasses this cache inside transactions. Use a dedicated pool for each dataset and clear it after restoring a backup. Only enable caching on custom stores that guarantee immutable, committed publications.

## Commands and profiler

Install Symfony Console to enable these commands. Use files matching the configured allowlists. For sensitive inputs, pass a file via `@path` to avoid leaving facts in shell history.

```sh
php bin/console rules:validate approval.json
php bin/console rules:explain approval.json @order.json --at=2027-01-01T10:00:00Z
php bin/console rules:history approval
```

Use `--diagnostic` to evaluate skipped conditions in visited rules. The history command reads the configured repository.

With the Symfony profiler enabled and WebProfilerBundle installed, the PBRe panel counts evaluations and displays up to 100 entries per request. It stores rule IDs, matched IDs, action counts and timings. Input facts, action payloads and traces are omitted. Set `pbre.profiler: false` to disable the collector.
