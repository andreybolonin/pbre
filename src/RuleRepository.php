<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Internal\VersionDiff;
use Pbre\Storage\AuditEntry;
use Pbre\Storage\Change;
use Pbre\Storage\Revision;
use Pbre\Storage\RevisionConflict;
use Pbre\Storage\RevisionStore;

final readonly class RuleRepository implements RuleRepositoryInterface
{
    public function __construct(
        private RevisionStore $store,
        private RuleEngine $engine = new RuleEngine(),
    ) {
    }

    public function revision(string $id): int
    {
        return $this->store->latest($id)?->entry->revision ?? 0;
    }

    /** Read editable content and its concurrency token in the same snapshot. */
    public function checkout(string $id): RuleSnapshot
    {
        $state = $this->store->latest($id);

        return new RuleSnapshot(
            $id,
            $state?->entry->revision ?? 0,
            $state?->entry->version ?? 0,
            null === $state?->published ? null : $this->decode($id, $state->published),
            null === $state?->draft ? null : $this->decode($id, $state->draft),
        );
    }

    public function find(string $id, ?int $version = null): Rule|RuleSet|null
    {
        $json = $this->lookup($id, $version)?->published;

        return null === $json ? null : $this->decode($id, $json);
    }

    public function draft(string $id): Rule|RuleSet|null
    {
        $json = $this->store->latest($id)?->draft;

        return null === $json ? null : $this->decode($id, $json);
    }

    public function save(Rule|RuleSet $definition, int $expectedRevision, string $actor, string $reason): AuditEntry
    {
        $id = $definition->id;
        $current = $this->current($id, $expectedRevision);

        return $this->commit($id, $current, Change::Saved, $actor, $reason, $current?->published, $this->engine->toJson($definition));
    }

    public function publish(string $id, int $expectedRevision, string $actor, string $reason): AuditEntry
    {
        $current = $this->current($id, $expectedRevision);
        $draft = $current->draft ?? throw new \LogicException('No draft for '.$id);
        $this->decode($id, $draft);

        return $this->commit($id, $current, Change::Published, $actor, $reason, $draft, null);
    }

    public function discardDraft(string $id, int $expectedRevision, string $actor, string $reason): AuditEntry
    {
        $current = $this->current($id, $expectedRevision);
        if (null === $current?->draft) {
            throw new \LogicException('No draft for '.$id);
        }

        return $this->commit($id, $current, Change::DraftDiscarded, $actor, $reason, $current->published, null);
    }

    public function archive(string $id, int $expectedRevision, string $actor, string $reason): AuditEntry
    {
        $current = $this->current($id, $expectedRevision);
        if (null === $current?->published) {
            throw new \LogicException('No active publication for '.$id);
        }

        return $this->commit($id, $current, Change::Archived, $actor, $reason, null, $current->draft);
    }

    public function rollback(string $id, int $version, int $expectedRevision, string $actor, string $reason): AuditEntry
    {
        $current = $this->current($id, $expectedRevision);
        if (null !== $current?->draft) {
            throw new \LogicException('Discard or publish the pending draft before rollback.');
        }
        $json = $this->lookup($id, $version)->published ?? throw new \OutOfBoundsException('Unknown version for '.$id);
        $this->decode($id, $json);

        return $this->commit($id, $current, Change::RolledBack, $actor, $reason, $json, null, $version);
    }

    /** @return list<AuditEntry> */
    public function history(string $id): array
    {
        return iterator_to_array($this->store->history($id), false);
    }

    /** @return list<array<string, mixed>> */
    public function diff(string $id, int $from, int $to): array
    {
        $before = $this->lookup($id, $from)->published ?? throw new \OutOfBoundsException('Unknown version '.$from);
        $after = $this->lookup($id, $to)->published ?? throw new \OutOfBoundsException('Unknown version '.$to);

        return VersionDiff::compare($before, $after);
    }

    /** @param array<array-key, mixed>|Context|ContextProvider $context */
    public function evaluate(
        string $id,
        array|Context|ContextProvider $context,
        ?int $version = null,
        ?\DateTimeInterface $at = null,
        bool $trace = false,
        bool $diagnostic = false,
    ): VersionedDecision {
        // Read the definition and its version together, even during concurrent publication.
        $snapshot = $this->lookup($id, $version);
        if (null === $snapshot?->published) {
            throw new \OutOfBoundsException('No matching publication for '.$id);
        }
        $time = null === $at ? new \DateTimeImmutable('now', new \DateTimeZone('UTC')) : \DateTimeImmutable::createFromInterface($at);
        $definition = $this->decode($id, $snapshot->published);

        return new VersionedDecision($id, $snapshot->entry->version, $time, $this->engine->evaluate($definition, $context, $trace, $diagnostic, $time));
    }

    private function lookup(string $id, ?int $version): ?Revision
    {
        if (null === $version) {
            return $this->store->latest($id);
        }
        if ($version < 1) {
            throw new \InvalidArgumentException('Versions start at one.');
        }

        return $this->store->published($id, $version);
    }

    private function decode(string $id, string $json): Rule|RuleSet
    {
        $definition = $this->engine->fromJson($json);
        if ($definition->id !== $id) {
            throw new \UnexpectedValueException('Stored definition ID mismatch.');
        }

        return $definition;
    }

    private function current(string $id, int $expectedRevision): ?Revision
    {
        $current = $this->store->latest($id);
        if (($current?->entry->revision ?? 0) !== $expectedRevision) {
            throw new RevisionConflict('Stale revision for '.$id);
        }

        return $current;
    }

    private function commit(
        string $id,
        ?Revision $current,
        Change $change,
        string $actor,
        string $reason,
        ?string $published,
        ?string $draft,
        ?int $sourceVersion = null,
    ): AuditEntry {
        $entry = new AuditEntry(
            $id,
            ($current?->entry->revision ?? 0) + 1,
            ($current?->entry->version ?? 0) + (int) $change->publishes(),
            $change,
            $actor,
            $reason,
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
            $sourceVersion,
        );
        $this->store->append(new Revision($entry, $published, $draft));

        return $entry;
    }
}
