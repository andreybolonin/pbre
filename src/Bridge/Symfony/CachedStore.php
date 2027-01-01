<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony;

use Doctrine\DBAL\Connection;
use Pbre\Storage\Revision;
use Pbre\Storage\RevisionStore;
use Psr\Cache\CacheItemPoolInterface;

/** Cache immutable publications only. Read active versions and drafts directly. */
final readonly class CachedStore implements RevisionStore
{
    public function __construct(
        private RevisionStore $store,
        private CacheItemPoolInterface $pool,
        private string $namespace,
        private ?Connection $connection = null,
    ) {
    }

    public function latest(string $id): ?Revision
    {
        return $this->store->latest($id);
    }

    public function published(string $id, int $version): ?Revision
    {
        if ($this->connection?->isTransactionActive()) {
            return $this->store->published($id, $version);
        }

        $key = hash('sha256', serialize(['pbre.v1', $this->namespace, $id, $version]));
        $item = $this->pool->getItem($key);
        if ($item->isHit()) {
            return Revision::fromJson($item->get(), $id);
        }
        $revision = $this->store->published($id, $version);
        if (null !== $revision) {
            $this->pool->save($item->set($revision->toJson()));
        }

        return $revision;
    }

    public function history(string $id): iterable
    {
        return $this->store->history($id);
    }

    public function append(Revision $revision): void
    {
        $this->store->append($revision);
    }
}
