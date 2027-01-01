<?php

declare(strict_types=1);

namespace Pbre;

interface ContextProvider
{
    /** @return array<string, mixed> */
    public function toRuleContext(): array;
}
