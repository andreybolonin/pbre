<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Pbre\RuleEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IntegerTest extends TestCase
{
    public static function largeIds(): iterable
    {
        yield 'positive overflow' => ['9223372036854775808', '9223372036854775809'];
        yield 'negative overflow' => ['-9223372036854775809', '-9223372036854775810'];
    }

    #[DataProvider('largeIds')]
    public function testLargeIdentifiersRemainDistinct(string $id, string $next): void
    {
        $json = <<<JSON
            {
                "schemaVersion": 1, "id": "route",
                "conditions": {"field":"id","operator":"eq","value":$id},
                "actions": [{"type":"route","parameters":{"ids":[$id,$next]}}]
            }
            JSON;
        $engine = new RuleEngine();
        $rule = $engine->fromJson($json);
        $copy = $engine->fromJson($engine->toJson($rule));

        foreach ([$rule, $copy] as $definition) {
            $result = $engine->evaluate($definition, ['id' => $id]);
            self::assertTrue($result->matched());
            self::assertFalse($engine->evaluate($definition, ['id' => $next])->matched());
            self::assertSame([$id, $next], $result->actions()[0]->parameters['ids']);
        }
    }

    public function testNativeIntegerBoundariesRemainIntegers(): void
    {
        $min = PHP_INT_MIN;
        $max = PHP_INT_MAX;
        $json = <<<JSON
            {
                "schemaVersion":1, "id":"boundaries",
                "conditions":{"field":"n","operator":"in","value":[$min,$max]},
                "actions":[{"type":"yes"}]
            }
            JSON;
        $engine = new RuleEngine();
        $rule = $engine->fromJson($json);
        self::assertTrue($engine->evaluate($rule, ['n' => $min])->matched());
        self::assertTrue($engine->evaluate($rule, ['n' => $max])->matched());
        self::assertFalse($engine->evaluate($rule, ['n' => (string) $max])->matched());
    }

    public function testOverflowingNumericThresholdIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new RuleEngine())->fromJson(<<<'JSON'
            {
                "schemaVersion":1, "id":"large-threshold",
                "conditions":{"field":"total","operator":"gt","value":9223372036854775808},
                "actions":[{"type":"flag"}]
            }
            JSON);
    }
}
