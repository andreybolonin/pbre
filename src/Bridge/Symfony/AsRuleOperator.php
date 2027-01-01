<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsRuleOperator
{
    public function __construct(public string $name)
    {
    }
}
