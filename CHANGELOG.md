# Changelog

## [0.4.0](https://github.com/andreybolonin/pbre/releases/tag/v0.4.0) · 2027-01-01

* Compare two fields with `FieldRef` and fluent helpers. Calculate thresholds and deadlines using bounded arithmetic and time expressions.
* Add `ContextSchema`, `ActionSchema` and opt-in strict checks. Validate required and nullable fields, list items, types and allowed values before selecting a fallback.
* Bind action parameters to facts and expressions. Validate the selected plan before it reaches handlers or Messenger.
* Extend JSON v1 with explicit `expression` and `bindings` properties. Literal maps keep their meaning. See the [migration notes and examples](docs/expressions.md).
* Configure the same checks through the Symfony bundle using `context_schema`, `action_schema` and `strict`.

## [0.3.0](https://github.com/andreybolonin/pbre/releases/tag/v0.3.0) · 2027-01-01

* Integrate PBRe into Symfony 7.4 and 8.x with the optional [Symfony bundle](docs/symfony.md). Autowire the engine, repository and action executor, and register operators and handlers with PHP attributes.
* Configure storage and cache immutable published versions. The DBAL driver bypasses the cache during transactions.
* Dispatch selected actions through Messenger when the application explicitly executes a decision.
* Validate definitions, explain decisions and inspect rule history from the console. Inspect evaluation timings and matches in the Symfony profiler.
* Allow an optional decision listener on `RuleEngine` for profiling successful evaluations.

## [0.2.0](https://github.com/andreybolonin/pbre/releases/tag/v0.2.0) · 2027-01-01

* Store rules and complete rule sets in memory, local JSON files or an optional Doctrine DBAL database.
* Edit a single draft per ID, publish atomically, archive and restore any previous publication as a new version.
* Detect concurrent edits with revision checks and record the actor, reason, time and rollback source of every successful change.
* Diff publications, evaluate a specific version and opt into a separate DBAL execution log with explicit retention.

The JSON v1 format and the 0.1 evaluation API are unchanged. Existing consumers can continue to use the engine without storage or Doctrine. See the [storage guide](docs/storage.md).

## [0.1.0](https://github.com/andreybolonin/pbre/releases/tag/v0.1.0) · 2027-01-01

PBRe's first public release evaluates business rules in PHP 8.4+ with no runtime Composer dependencies.

* Define rules in PHP or import and export JSON v1 with the bundled schema.
* Combine nested conditions, list predicates, time windows and custom operators.
* Choose a matching strategy, order rules by priority, apply exclusions and specify fallback actions.
* Inspect a decision tree with skipped branches and field redaction. Invoke registered action handlers separately.
* Compare policies over a stream of inputs, count matches and test rules with PHPUnit.

Integer literals outside the PHP integer range are imported as decimal strings. They remain exact for identifier comparisons. Numeric thresholds must fit the supported numeric types.

The 0.x API may change between minor versions. Persistence, version storage and a visual editor are outside this release.
