<?php

declare(strict_types=1);

namespace Pbre\Storage;

interface RevisionStore
{
    public function latest(string $id): ?Revision;

    /** Return the revision that published this version, including past releases. */
    public function published(string $id, int $version): ?Revision;

    /** @return iterable<AuditEntry> Oldest first. */
    public function history(string $id): iterable;

    /**
     * Atomically append the next revision of this ID or leave the store unchanged.
     *
     * @throws RevisionConflict If a revision was skipped or already committed.
     */
    public function append(Revision $revision): void;
}
