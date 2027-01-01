# Typed policies and expressions in PBRe 0.4

Run `php examples/policies.php` to try four [example policies](../examples/policies.php). The example uses synthetic data and only evaluates proposed actions.

## Reject invalid orders before choosing a fallback

An order total may arrive as a string from a database driver. Convert it explicitly in the application after checking range, currency and units. A context schema rejects the wrong type without selecting a rule or fallback.

```php
use Pbre\{Action, ActionSchema, Condition, ContextSchema, FieldRef, Rule, RuleEngine};

$engine = new RuleEngine(
    contextSchema: new ContextSchema([
        'order.id' => 'string',
        'order.total' => 'int',
        'employee.approval_limit' => 'int',
        'order.note' => ['type' => 'string', 'required' => false, 'nullable' => true],
    ]),
    actionSchema: new ActionSchema([
        'review' => ['order' => 'string', 'team' => ['type' => 'string', 'enum' => ['finance', 'sales']]],
    ]),
    strict: true,
);

$rule = Rule::create('over_limit')
    ->when(Condition::field('order.total')->greaterThanField('employee.approval_limit'))
    ->then(Action::create('review', [
        'team' => 'finance',
        'order' => FieldRef::of('order.id'),
    ]));

$decision = $engine->evaluate($rule, [
    'order' => ['id' => 'PO-48', 'total' => 125_000],
    'employee' => ['approval_limit' => 100_000],
]);
```

The action contains `['team' => 'finance', 'order' => 'PO-48']`. Invalid definitions, inputs and bindings raise `InvalidArgumentException`. Handle these failures separately from a valid decision with no matches.

## Contracts and strict mode

Each schema entry is a type name or a specification with `type`, `required` (default true), `nullable` (default false) and an optional nonempty `enum` of allowed values. Comparisons are strict. A nullable value may be null regardless of the enum. A field marked optional may be absent. These settings are independent.

| Type | Accepted input |
| --- | --- |
| `int` | PHP integer |
| `number` | Integer or finite float |
| `bool` | Boolean |
| `string` | String |
| `date` | Valid YYYY-MM-DD, ISO timestamp with time zone or DateTimeInterface |
| `list` | PHP list |
| `array` | Any PHP array |

* A configured context schema always checks every declared field before evaluation, including fields on skipped branches. Extra facts can coexist with the schema. Declare both `items: list` and `items[].quantity: int` to check every quantity. The latter requires a list even if it is empty. Use `items[].value` for scalar rows in predicates.
* With `strict: true`, the engine additionally rejects undeclared rule paths when a context schema exists. At evaluation it checks visited operators for missing fields and incompatible input, such as a string in a numeric comparison. Presence checks `exists` and `missing` can still examine absent fields. Guard optional data with a presence check. Diagnostic tracing also visits short-circuited conditions.
* Strict mode alone cannot validate skipped branches or infer the business meaning of a value. Declare required fields in a schema. Existing `fields` and `actions` allowlists remain in effect. Their list paths use `items.quantity` as before.
* An action schema is a closed map of action types and their parameters. Declare parameterless actions with an empty map. Validation checks literal values and required names at definition time. Dynamic values are checked once resolved on a selected action, including fallbacks. For independently constructed decisions, pass the schema to `new Pbre\ActionExecutor($schema)` for a preflight check.
* Context providers and custom operators must be deterministic and side-effect free. The application owns the schemas. Use a compatible schema and operator set to replay old publications.

## Field references and arithmetic

Use `equalsField`, `notEqualsField`, `greaterThanField`, `greaterThanOrEqualField`, `lessThanField`, `lessThanOrEqualField`, `beforeField` or `afterField`. A field reference on the right of a condition resolves within the current row in `some`, `every` and `none`. Action bindings read the root context. Missing references throw when evaluated. The engine resolves only selected actions.

```php
use Pbre\Expression;

$threshold = Expression::divide(Expression::multiply(FieldRef::of('limit'), 80), 100);
$warning = Condition::field('used')->greaterThanOrEqual($threshold);
$remaining = Expression::subtract(FieldRef::of('limit'), FieldRef::of('used'));
```

`add`, `subtract`, `multiply` and `divide` accept numbers, field references or nested expressions. Division can produce a fractional float. Division by zero, non-finite numbers and integer overflow raise errors. Use integral minor units for money and avoid fractional calculations where exact rounding is required. Each reference and expression node consumes the engine's depth and condition budget. The expression vocabulary is fixed and contains no facility for invoking arbitrary functions.

## Dates and durations

* `Expression::at()` uses the supplied evaluation instant. Pass `at:` explicitly to the engine or simulator. The repository records the instant it uses.
* `Expression::addSeconds($date, $seconds)` shifts by signed whole seconds in UTC. `Expression::secondsBetween($start, $end)` returns end minus start in seconds, including fractional seconds when present.
* `withinLastSeconds(900)` and `withinNextSeconds(900)` include both boundaries. `olderThanSeconds(900)` excludes an age of exactly 900 seconds. Durations for these helpers are non-negative. They compile to ordinary conditions over the evaluation time.
* Calculated timestamps and DateTimeInterface action parameters become UTC strings with six fractional digits. Plain string references preserve their original representation. A day here means 86,400 elapsed seconds. Supply business calendars from the application.

## JSON v1 compatibility

Existing `value` and `parameters` maps remain literals, even if they contain `field` or `op`. A binary condition can replace `value` with `expression`. A top-level action parameter can be supplied through `bindings` instead of `parameters`. Duplicate parameter names across the two maps are rejected. Literal parameters precede bindings in the resolved action. See the [complete JSON example](../examples/approval-limit.json) and [schema](../schema/rules-v1.json).

```json
{
    "field": "used",
    "operator": "gte",
    "expression": {
        "op": "divide",
        "left": {"op": "multiply", "left": {"field": "limit"}, "right": 80},
        "right": 100
    }
}
```

Other operation names are `add`, `subtract`, `add_seconds`, `seconds_between` and the zero-argument `{"op":"at"}`. The engine checks runtime types, field access, action parameters and limits in addition to JSON Schema validation.

No database migration is needed. Upgrade all readers and workers before publishing rules that use the new properties. Older readers reject them. Existing rules keep their previous behavior when the optional checks are disabled.

Traces redact both sides of a comparison when either side references a sensitive path. Action parameters are business outputs and can contain sensitive data. Limit the fields available to rule authors and protect messages and logs accordingly.
