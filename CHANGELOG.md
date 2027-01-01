# Changelog

## [0.1.0](https://github.com/andreybolonin/pbre/releases/tag/v0.1.0) · 2027-01-01

PBRe's first public release evaluates business rules in PHP 8.4+ with no runtime Composer dependencies.

* Define rules in PHP or import and export JSON v1 with the bundled schema.
* Combine nested conditions, list predicates, time windows and custom operators.
* Choose a matching strategy, order rules by priority, apply exclusions and specify fallback actions.
* Inspect a decision tree with skipped branches and field redaction. Invoke registered action handlers separately.
* Compare policies over a stream of inputs, count matches and test rules with PHPUnit.

Integer literals outside the PHP integer range are imported as decimal strings. They remain exact for identifier comparisons. Numeric thresholds must fit the supported numeric types.

The 0.x API may change between minor versions. Persistence, version storage and a visual editor are outside this release.
