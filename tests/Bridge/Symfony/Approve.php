<?php

declare(strict_types=1);

namespace Pbre\Tests\Bridge\Symfony;

use Pbre\Action;
use Pbre\Bridge\Symfony\AsRuleAction;

#[AsRuleAction('approval')]
final class Approve
{
    public bool $called = false;

    public function __invoke(Action $action): void
    {
        $this->called = 'approval' === $action->type;
    }
}
