<?php

declare(strict_types=1);

namespace Pbre;

interface OperatorInterface
{
    public function evaluate(mixed $value, mixed $operand): bool;
}
