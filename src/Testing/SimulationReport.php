<?php

declare(strict_types=1);

namespace Pbre\Testing;

final readonly class SimulationReport
{
    /**
     * @param array<array-key, int> $previousHits
     * @param array<array-key, int> $candidateHits
     */
    public function __construct(
        public int $total,
        public int $changed,
        public array $previousHits,
        public array $candidateHits,
        public int $changedActions,
    ) {
    }

    /** @return list<string> */
    public function uncovered(): array
    {
        return array_map(strval(...), array_keys($this->candidateHits, 0, true));
    }
}
