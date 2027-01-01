# Storage and publication history

[Run the lifecycle example](../examples/versions.php) with `php examples/versions.php` after `composer install`. A `Pbre\RuleRepository` implements `Pbre\RuleRepositoryInterface` and uses one `Pbre\Storage\RevisionStore`. Pass the same configured `RuleEngine` that you use for evaluation. This lets the repository validate custom operators and field and action allowlists on load, publication and rollback.

## Edit, publish and restore

Each ID owns an independent history and one draft slot. A rule set includes its member definitions, strategy and fallback in one document. Saving a standalone member elsewhere does not change an existing set. Choose unique IDs across rules and sets, and scope IDs to the tenant in your application.

| Call | Effect on success |
| --- | --- |
| `checkout($id)` | One snapshot containing revision, last publication number, currently active definition and draft. A new ID starts at revision 0 and version 0. |
| `save($definition, $expectedRevision, $actor, $reason)` | Creates or replaces a draft. The active definition stays in effect. |
| `publish($id, $expectedRevision, $actor, $reason)` | Revalidates the draft, makes it active and clears the draft slot. |
| `discardDraft(...)` | Drops the pending draft without changing the active version. |
| `archive(...)` | Removes the active publication from current reads. Preserves any draft and all earlier versions. |
| `rollback($id, $version, $expectedRevision, $actor, $reason)` | Republishes the specified version under a new number. Resolve a pending draft first. |

Every successful mutation returns an `AuditEntry`. Its `revision` advances on **every edit**, including saves, discards and archives. Its `version` is the last publication number and advances only on publication and rollback. For example, saving, publishing, editing and publishing produces revisions 1–4 and versions 0, 1, 1 and 2. Restoring version 1 now produces revision 5, version 3 and `sourceVersion` 1. Readers see either the entire previous set or the entire new set.

```php
$view = $repo->checkout('approval');
$editable = $view->draft ?? $view->published;
// For a single rule, create an updated copy.
$edited = $editable->priority(25);
$draft = $repo->save($edited, $view->revision, 'user-42', 'Process urgent orders first');
$repo->publish('approval', $draft->revision, 'reviewer-7', 'Verified on sample orders');
```

Keep the revision from checkout with the edit form. If another writer commits first, `Pbre\Storage\RevisionConflict` prevents stale writes. Load a fresh snapshot and reconcile both edits. Blindly retrying a publication with a fresh revision could publish someone else's draft. Authorize the operation in the host application and use its authenticated actor ID.

`find($id)` returns the active rule or set, or null when unpublished. `draft($id)` reads the draft. `find($id, version: 1)` can still read an archived publication. Unknown versions return null on lookup. Trying to evaluate, restore or compare an unknown publication throws `OutOfBoundsException`. Illegal transitions throw `LogicException`.

`history($id)` returns metadata oldest first, including actor, reason and UTC timestamp. `diff($id, 1, 2)` describes changes using JSON Pointer paths with add, remove and replace operations. Lists are compared by position. The diff contains rule operands and parameters, so treat it like the original rules.

## Choose a store

```php
use Pbre\RuleRepository;
use Pbre\Storage\InMemoryStore;
use Pbre\Storage\JsonFileStore;

$temporary = new RuleRepository(new InMemoryStore(), $engine);
$persistent = new RuleRepository(new JsonFileStore('/var/lib/example/rules'), $engine);
```

The memory store lasts for the lifetime of the store object. For the file store, create a private directory on a local filesystem with advisory locking and atomic file replacement. A separate lock file coordinates writers per ID. Each commit replaces one history file. Keep the lock files in place. Reads and edits load the full history for the selected ID. This suits small histories. Use DBAL for larger histories or multiple hosts. Atomic replacement alone does not guarantee durability after power loss.

For DBAL install `composer require doctrine/dbal:^4.3`. The adapter was tested with SQLite via `pdo_sqlite`. Use an existing DBAL connection, including one obtained from a Doctrine ORM entity manager.

```php
use Doctrine\DBAL\DriverManager;
use Pbre\RuleRepository;
use Pbre\Storage\DbalStore;
use Pbre\Storage\DbalExecutionLog;

$db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => '/var/lib/example/rules.sqlite']);
$store = new DbalStore($db);
$log = new DbalExecutionLog($db);

// Run these setup calls once during installation, outside business transactions.
$store->createSchema(); // pbre_revisions
$log->createSchema();   // pbre_executions, optional

$repo = new RuleRepository($store, $engine);
```

One insert stores both the updated snapshot and its audit metadata. The primary key prevents two writers from committing the same revision. An enclosing transaction on the same connection can roll back the mutation and audit together. Store snapshots retain draft and active definitions and are append-only through the repository. Plan for storage growth and restrict database and directory access. The history is not a tamper-proof ledger.

## Replay and optional execution logging

```php
$run = $repo->evaluate('approval', $input, trace: true);
$record = $log->record('checkout-482-attempt-1', $run);

// Later, recover the original input from the application.
$record = $log->find('checkout-482-attempt-1');
$replay = $repo->evaluate($record->id, $originalInput,
    version: $record->version, at: new DateTimeImmutable($record->evaluatedAt));

$removed = $log->purgeBefore(new DateTimeImmutable('-90 days'));
```

`evaluate()` reads a publication and its number from a single snapshot. It uses the supplied instant or captures the current UTC time. It returns a `VersionedDecision` without executing handlers. To reproduce a decision, retain the original input, operator implementations, engine configuration, publication number and evaluation time. No input is stored automatically.

The optional execution log records a unique application reference, rule ID, publication number, evaluation and logging times, and matched rule IDs. It omits inputs, traces and action parameters. A duplicate reference fails the insert. Schedule `purgeBefore()` in your application to remove entries recorded strictly before the cutoff. This leaves rule versions and their change history intact.
