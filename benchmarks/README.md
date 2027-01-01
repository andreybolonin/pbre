# Local benchmarks

Run `php benchmarks/run.php` in a source checkout after `composer install`. The benchmark uses the public API without additional tools.

Each scenario warms up ten calls and reports the median time per call over five batches. Calls is the size of one batch. Peak KiB is the highest increase in PHP memory usage over a batch baseline, excluding prebuilt inputs and definitions. It includes a small amount of measurement overhead.

JSON import includes decoding and validation. The discount scenarios use the same matching customer with and without tracing. The rule sets use AllMatches, equal priorities and exactly one match in the final rule. Evaluation includes validation, ordering and decision construction. No handlers run.

Compare results on the same host, PHP version and configuration. These microbenchmarks do not estimate application throughput.
