<?php

declare(strict_types=1);

namespace Pbre\Storage;

/**
 * The complete state after one edit. Definitions use the engine's JSON format.
 */
final readonly class Revision
{
    public function __construct(
        public AuditEntry $entry,
        public ?string $published,
        public ?string $draft,
    ) {
        if ((null !== $published && 0 === $entry->version)
            || ($entry->change->publishes() && (null === $published || null !== $draft))
            || (Change::Saved === $entry->change && null === $draft)
            || (Change::Archived === $entry->change && null !== $published)
            || (Change::DraftDiscarded === $entry->change && null !== $draft)
        ) {
            throw new \InvalidArgumentException('Invalid stored rule state.');
        }
    }

    public function toJson(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    public static function fromJson(string $json, string $id): self
    {
        return self::fromArray(json_decode($json, true, 8, JSON_THROW_ON_ERROR), $id);
    }

    /** @internal */
    public static function fromArray(mixed $data, string $id): self
    {
        if (!is_array($data) || !is_array($data['entry'] ?? null) || ($data['entry']['id'] ?? null) !== $id
            || !array_key_exists('published', $data) || !array_key_exists('draft', $data)
        ) {
            throw new \UnexpectedValueException('Invalid stored revision for '.$id);
        }
        $entry = $data['entry'];
        $entry['change'] = Change::from($entry['change'] ?? '');

        return new self(new AuditEntry(...$entry), $data['published'], $data['draft']);
    }
}
