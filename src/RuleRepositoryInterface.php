<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Storage\AuditEntry;

interface RuleRepositoryInterface
{
    public function checkout(string $id): RuleSnapshot;

    public function find(string $id, ?int $version = null): Rule|RuleSet|null;

    public function draft(string $id): Rule|RuleSet|null;

    public function revision(string $id): int;

    public function save(Rule|RuleSet $definition, int $expectedRevision, string $actor, string $reason): AuditEntry;

    public function publish(string $id, int $expectedRevision, string $actor, string $reason): AuditEntry;

    public function discardDraft(string $id, int $expectedRevision, string $actor, string $reason): AuditEntry;

    public function archive(string $id, int $expectedRevision, string $actor, string $reason): AuditEntry;

    public function rollback(string $id, int $version, int $expectedRevision, string $actor, string $reason): AuditEntry;

    /** @return list<AuditEntry> */
    public function history(string $id): array;

    /** @return list<array<string, mixed>> */
    public function diff(string $id, int $from, int $to): array;

    /** @param array<array-key, mixed>|Context|ContextProvider $context */
    public function evaluate(
        string $id,
        array|Context|ContextProvider $context,
        ?int $version = null,
        ?\DateTimeInterface $at = null,
        bool $trace = false,
        bool $diagnostic = false,
    ): VersionedDecision;
}
