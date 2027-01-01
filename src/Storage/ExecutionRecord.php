<?php

declare(strict_types=1);

namespace Pbre\Storage;

use Pbre\VersionedDecision;

/** Metadata for replay. The application owns the original input snapshot. */
final readonly class ExecutionRecord
{
    /** @param list<string> $matchedRules */
    public function __construct(
        public string $reference,
        public string $id,
        public int $version,
        public string $evaluatedAt,
        public array $matchedRules,
        public string $recordedAt,
    ) {
    }

    public static function capture(string $reference, VersionedDecision $result): self
    {
        if ('' === trim($reference)) {
            throw new \InvalidArgumentException('An execution reference is required.');
        }

        return new self(
            $reference,
            $result->id,
            $result->version,
            $result->at->format('Y-m-d\TH:i:s.uP'),
            $result->decision->matchedRules(),
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
        );
    }
}
