<?php

declare(strict_types=1);

namespace Pbre\Tests\Bridge\Symfony;

use Pbre\Bridge\Symfony\AsRuleOperator;
use Pbre\OperatorInterface;

#[AsRuleOperator('even')]
final class Even implements OperatorInterface
{
    public function evaluate(mixed $value, mixed $operand): bool
    {
        return 0 === $value % 2;
    }
}
