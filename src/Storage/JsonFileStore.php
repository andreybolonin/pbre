<?php

declare(strict_types=1);

namespace Pbre\Storage;

/**
 * One atomically replaced JSON history per ID. The directory must be on a
 * local filesystem supporting advisory locks and atomic rename.
 */
final readonly class JsonFileStore implements RevisionStore
{
    private string $directory;

    public function __construct(string $directory)
    {
        $path = realpath($directory);
        if (false === $path || !is_dir($path)) {
            throw new \InvalidArgumentException('Expected an existing storage directory.');
        }
        $this->directory = $path;
    }

    public function latest(string $id): ?Revision
    {
        $rows = $this->read($id);

        return $rows ? $rows[array_key_last($rows)] : null;
    }

    public function published(string $id, int $version): ?Revision
    {
        foreach ($this->read($id) as $row) {
            if ($row->entry->version === $version && $row->entry->change->publishes()) {
                return $row;
            }
        }

        return null;
    }

    public function history(string $id): iterable
    {
        foreach ($this->read($id) as $row) {
            yield $row->entry;
        }
    }

    public function append(Revision $revision): void
    {
        $entry = $revision->entry;
        $path = $this->path($entry->id);
        // Keep the lock on a separate inode because rename replaces the data file.
        $lock = fopen($path.'.lock', 'c');
        if (false === $lock) {
            throw new \RuntimeException('Cannot open rule lock.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Cannot acquire rule lock.');
            }
            $rows = $this->read($entry->id);
            if ($entry->revision !== count($rows) + 1) {
                throw new RevisionConflict('Stale revision for '.$entry->id);
            }
            $rows[] = $revision;
            $this->replace($path, json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } finally {
            fclose($lock);
        }
    }

    private function path(string $id): string
    {
        return $this->directory.'/'.hash('sha256', $id).'.json';
    }

    /** @return list<Revision> */
    private function read(string $id): array
    {
        $path = $this->path($id);
        clearstatcache(true, $path);
        if (!is_file($path)) {
            return [];
        }
        $data = file_get_contents($path);
        if (false === $data) {
            throw new \RuntimeException('Cannot read rule history.');
        }
        $records = json_decode($data, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($records) || !$records || !array_is_list($records)) {
            throw new \UnexpectedValueException('Invalid rule history.');
        }
        $rows = [];
        foreach ($records as $index => $record) {
            $row = Revision::fromArray($record, $id);
            if ($row->entry->revision !== $index + 1) {
                throw new \UnexpectedValueException('Inconsistent rule history.');
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function replace(string $path, string $contents): void
    {
        $temp = tempnam($this->directory, 'pbre-');
        if (false === $temp) {
            throw new \RuntimeException('Cannot create temporary file.');
        }
        try {
            if (dirname($temp) !== $this->directory || strlen($contents) !== file_put_contents($temp, $contents) || !rename($temp, $path)) {
                throw new \RuntimeException('Cannot persist rule history.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
