<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class AsRuleAction
{
    public function __construct(public string $name)
    {
    }
}
