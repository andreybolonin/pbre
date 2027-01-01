<?php

declare(strict_types=1);

namespace Pbre\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Pbre\VersionedDecision;

/** Optional execution metadata with retention independent of the change history. */
final readonly class DbalExecutionLog
{
    private const string TABLE = 'pbre_executions';

    public function __construct(private Connection $connection)
    {
    }

    public function createSchema(): void
    {
        $table = Table::editor()->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('execution_key')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('recorded_at')->setTypeName(Types::STRING)->setLength(27)->create(),
                Column::editor()->setUnquotedName('payload')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('execution_key')->create())
            ->create();
        $this->connection->createSchemaManager()->createTable($table);
    }

    public function record(string $reference, VersionedDecision $result): ExecutionRecord
    {
        $record = ExecutionRecord::capture($reference, $result);
        $this->connection->insert(self::TABLE, [
            'execution_key' => hash('sha256', $reference),
            'recorded_at' => $record->recordedAt,
            'payload' => json_encode($record, JSON_THROW_ON_ERROR),
        ]);

        return $record;
    }

    public function find(string $reference): ?ExecutionRecord
    {
        $json = $this->connection->fetchOne(
            'SELECT payload FROM '.self::TABLE.' WHERE execution_key = ?',
            [hash('sha256', $reference)],
        );

        return false === $json ? null : new ExecutionRecord(...json_decode($json, true, 8, JSON_THROW_ON_ERROR));
    }

    public function purgeBefore(\DateTimeInterface $cutoff): int
    {
        $utc = \DateTimeImmutable::createFromInterface($cutoff)->setTimezone(new \DateTimeZone('UTC'));

        return (int) $this->connection->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE recorded_at < ?',
            [$utc->format('Y-m-d\TH:i:s.u\Z')],
        );
    }
}
