<?php

declare(strict_types=1);

namespace Pbre;

final readonly class VersionedDecision
{
    public function __construct(
        public string $id,
        public int $version,
        public \DateTimeImmutable $at,
        public Decision $decision,
    ) {
    }
}
