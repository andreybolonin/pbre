<?php

declare(strict_types=1);

namespace Pbre\Storage;

final class InMemoryStore implements RevisionStore
{
    /** @var array<string, list<Revision>> */
    private array $records = [];

    public function latest(string $id): ?Revision
    {
        $rows = $this->records[$id] ?? [];

        return $rows ? $rows[array_key_last($rows)] : null;
    }

    public function published(string $id, int $version): ?Revision
    {
        foreach ($this->records[$id] ?? [] as $row) {
            if ($row->entry->version === $version && $row->entry->change->publishes()) {
                return $row;
            }
        }

        return null;
    }

    public function history(string $id): iterable
    {
        foreach ($this->records[$id] ?? [] as $row) {
            yield $row->entry;
        }
    }

    public function append(Revision $revision): void
    {
        $entry = $revision->entry;
        if ($entry->revision !== 1 + count($this->records[$entry->id] ?? [])) {
            throw new RevisionConflict('Stale revision for '.$entry->id);
        }
        $this->records[$entry->id][] = $revision;
    }
}
