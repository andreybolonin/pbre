<?php

declare(strict_types=1);

namespace Pbre\Storage;

final readonly class AuditEntry
{
    public function __construct(
        public string $id,
        public int $revision,
        public int $version,
        public Change $change,
        public string $actor,
        public string $reason,
        public string $timestamp,
        public ?int $sourceVersion = null,
    ) {
        if ('' === trim($id) || '' === trim($actor) || '' === trim($reason)) {
            throw new \InvalidArgumentException('An ID, actor and reason are required.');
        }
        if ($revision < 1 || $version < 0 || $version > $revision
            || ($change->publishes() && 0 === $version)
            || (Change::RolledBack === $change) !== (null !== $sourceVersion)
            || (null !== $sourceVersion && ($sourceVersion < 1 || $sourceVersion >= $version))
        ) {
            throw new \InvalidArgumentException('Invalid revision or publication number.');
        }
    }
}
