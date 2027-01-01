<?php

declare(strict_types=1);

namespace Pbre\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

final readonly class DbalStore implements RevisionStore
{
    private const string TABLE = 'pbre_revisions';

    public function __construct(private Connection $connection)
    {
    }

    /** Create the table once, outside application transactions. */
    public function createSchema(): void
    {
        $table = Table::editor()->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('rule_key')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('revision_no')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('publication_no')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payload')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('rule_key', 'revision_no')->create())
            ->create();
        $this->connection->createSchemaManager()->createTable($table);
    }

    public function latest(string $id): ?Revision
    {
        $json = $this->connection->createQueryBuilder()
            ->select('payload')->from(self::TABLE)
            ->where('rule_key = :id')->setParameter('id', hash('sha256', $id))
            ->orderBy('revision_no', 'DESC')->setMaxResults(1)
            ->fetchOne();

        return false === $json ? null : Revision::fromJson($json, $id);
    }

    public function published(string $id, int $version): ?Revision
    {
        $json = $this->connection->fetchOne(
            'SELECT payload FROM '.self::TABLE.' WHERE rule_key = ? AND publication_no = ?',
            [hash('sha256', $id), $version],
        );

        return false === $json ? null : Revision::fromJson($json, $id);
    }

    public function history(string $id): iterable
    {
        $rows = $this->connection->iterateColumn(
            'SELECT payload FROM '.self::TABLE.' WHERE rule_key = ? ORDER BY revision_no',
            [hash('sha256', $id)],
        );
        foreach ($rows as $json) {
            yield Revision::fromJson($json, $id)->entry;
        }
    }

    public function append(Revision $revision): void
    {
        $entry = $revision->entry;
        $key = hash('sha256', $entry->id);
        $latest = $this->connection->fetchOne(
            'SELECT MAX(revision_no) FROM '.self::TABLE.' WHERE rule_key = ?',
            [$key],
        );
        if ($entry->revision !== 1 + (int) $latest) {
            throw new RevisionConflict('Stale revision for '.$entry->id);
        }

        // Two editors may see the same head. The composite primary key decides
        // which one commits, including when both got past the check above.
        try {
            $this->connection->transactional(static function (Connection $db) use ($revision, $entry, $key): void {
                $db->insert(self::TABLE, [
                    'rule_key' => $key,
                    'revision_no' => $entry->revision,
                    'publication_no' => $entry->change->publishes() ? $entry->version : null,
                    'payload' => $revision->toJson(),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new RevisionConflict('Stale revision for '.$entry->id, previous: $e);
        }
    }
}
