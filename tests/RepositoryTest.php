<?php

declare(strict_types=1);

namespace Pbre\Tests;

use Doctrine\DBAL\DriverManager;
use Pbre\Action;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleRepository;
use Pbre\RuleSet;
use Pbre\Storage\Change;
use Pbre\Storage\DbalExecutionLog;
use Pbre\Storage\DbalStore;
use Pbre\Storage\InMemoryStore;
use Pbre\Storage\JsonFileStore;
use Pbre\Storage\RevisionConflict;
use Pbre\Storage\RevisionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RepositoryTest extends TestCase
{
    private string $dir;

    #[DataProvider('stores')]
    public function testStoreRejectsASecondAppendOfTheSameRevision(string $driver): void
    {
        [$a, $b] = $this->pair($driver);
        $repo = new RuleRepository($a);
        $repo->save(self::pricing(10), 0, 'editor', 'First');
        $stale = $b->latest('pricing');
        $repo->publish('pricing', 1, 'editor', 'Approved');

        try {
            $b->append($stale);
            self::fail('Duplicate revision committed.');
        } catch (RevisionConflict) {
            self::assertCount(2, $repo->history('pricing'));
            self::assertEquals(self::pricing(10), $repo->find('pricing'));
        }
    }

    #[DataProvider('stores')]
    public function testCheckoutAndEditingAnArchivedRule(string $driver): void
    {
        [$a, $b] = $this->pair($driver);
        $repo = new RuleRepository($a);
        $id = '../some/id:акция';
        $rule = Rule::create($id)->when(Condition::field('vip')->isTrue())->then(Action::create('tag'));
        $repo->save($rule, 0, 'editor', 'New rule');
        $repo->publish($id, 1, 'editor', 'Approved');
        $repo->save($rule->priority(5), 2, 'editor', 'New priority');
        $snapshot = (new RuleRepository($b))->checkout($id);
        self::assertSame(3, $snapshot->revision);
        self::assertSame(1, $snapshot->version);
        self::assertEquals($rule, $snapshot->published);
        self::assertEquals($rule->priority(5), $snapshot->draft);

        try {
            $repo->rollback($id, 1, $snapshot->revision, 'editor', 'Would lose draft');
            self::fail('Rollback replaced a pending draft.');
        } catch (\LogicException) {
            self::assertSame(3, $repo->revision($id));
        }
        $repo->archive($id, $snapshot->revision, 'editor', 'Temporarily stop');
        self::assertEquals($snapshot->draft, $repo->draft($id));
        $repo->publish($id, 4, 'editor', 'Resume');
        self::assertEquals($snapshot->draft, $repo->find($id));
        self::assertSame(2, $repo->checkout($id)->version);
        self::assertNull($repo->find($id, 3));
        self::assertNull($repo->find(strtoupper($id)));
    }

    #[DataProvider('stores')]
    public function testNoAuditOnInvalidMutation(string $driver): void
    {
        [$store] = $this->pair($driver);
        $repo = new RuleRepository($store);
        foreach ([
            static fn () => $repo->save(self::pricing(5), 0, '', 'Change'),
            static fn () => $repo->save(self::pricing(5), 0, 'a', ' '),
            static fn () => $repo->save(Rule::create('pricing'), 0, 'a', 'Incomplete'),
            static fn () => $repo->archive('pricing', 0, 'a', 'Not active'),
            static fn () => $repo->rollback('pricing', 4, 0, 'a', 'Missing'),
            static fn () => $repo->evaluate('pricing', []),
        ] as $call) {
            $failed = false;
            try {
                $call();
            } catch (\LogicException | \OutOfBoundsException) {
                $failed = true;
            }
            self::assertTrue($failed);
            self::assertSame([], $repo->history('pricing'));
        }
    }

    public function testOuterTransactionRollsBackPublicationWithAudit(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalStore($db);
        $store->createSchema();
        $repo = new RuleRepository($store);
        $repo->save(self::pricing(20), 0, 'owner', 'Draft');
        $db->beginTransaction();
        $repo->publish('pricing', 1, 'owner', 'Testing');
        self::assertNotNull($repo->find('pricing'));
        $db->rollBack();
        self::assertNull($repo->find('pricing'));
        self::assertCount(1, $repo->history('pricing'));
        self::assertSame(1, $repo->publish('pricing', 1, 'owner', 'Retry')->version);
    }

    public function testExecutionLogIsOptInAndPrunable(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $log = new DbalExecutionLog($db);
        $log->createSchema();
        $repo = new RuleRepository(new InMemoryStore());
        $repo->save(self::pricing(20), 0, 'user', 'Draft');
        $repo->publish('pricing', 1, 'user', 'Release');
        $at = new \DateTimeImmutable('2025-02-03T12:23:34.123456+03:00');
        $decision = $repo->evaluate('pricing', ['vip' => true, 'name' => 'private'], at: $at, trace: true);
        self::assertNull($log->find('ref1'));
        $entry = $log->record('ref1', $decision);
        self::assertEquals($entry, $log->find('ref1'));
        self::assertSame(['discount'], $entry->matchedRules);
        self::assertSame(1, $entry->version);
        self::assertEquals($at, new \DateTimeImmutable($entry->evaluatedAt));
        $payload = $db->fetchOne('SELECT payload FROM pbre_executions');
        foreach (['private', 'percent', 'trace', 'actual'] as $sensitive) {
            self::assertStringNotContainsString($sensitive, $payload);
        }
        $cutoff = new \DateTimeImmutable($entry->recordedAt);
        self::assertSame(0, $log->purgeBefore($cutoff));
        self::assertSame(1, $log->purgeBefore($cutoff->modify('+1 microsecond')));
        self::assertNull($log->find('ref1'));
        self::assertCount(2, $repo->history('pricing'));
    }

    public function testCorruptedFileIsNotOverwritten(): void
    {
        $repo = new RuleRepository(new JsonFileStore($this->dir));
        $repo->save(self::pricing(10), 0, 'a', 'Draft');
        [$path] = glob($this->dir.'/*.json');
        file_put_contents($path, '{');
        try {
            $repo->save(self::pricing(20), 1, 'a', 'Edit');
            self::fail('Invalid JSON was ignored.');
        } catch (\JsonException) {
            self::assertSame('{', file_get_contents($path));
        }
    }

    public function testDiffDistinguishesNullAndMissingAndEscapesJsonPointers(): void
    {
        $repo = new RuleRepository(new InMemoryStore());
        $rule = Rule::create('r')->when(Condition::field('enabled')->isTrue());
        $repo->save($rule->then(Action::create('a', ['a/b~' => null, 'list' => [0, 1, 2]])), 0, 'a', 'First');
        $repo->publish('r', 1, 'a', 'Launch');
        $repo->save($rule->then(Action::create('a', ['list' => [0], 'b' => null])), 2, 'a', 'Edit');
        $repo->publish('r', 3, 'a', 'Updated');
        self::assertSame([
            ['op' => 'remove', 'path' => '/actions/0/parameters/a~1b~0'],
            ['op' => 'remove', 'path' => '/actions/0/parameters/list/2'],
            ['op' => 'remove', 'path' => '/actions/0/parameters/list/1'],
            ['op' => 'add', 'path' => '/actions/0/parameters/b', 'value' => null],
        ], $repo->diff('r', 1, 2));
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/pbre-'.bin2hex(random_bytes(12));
        mkdir($this->dir, 0700);
    }

    protected function tearDown(): void
    {
        foreach (new \FilesystemIterator($this->dir) as $file) {
            unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    public static function stores(): iterable
    {
        yield 'memory' => ['memory'];
        yield 'json' => ['json'];
        yield 'sqlite' => ['sqlite'];
    }

    /** @return array{RevisionStore, RevisionStore} */
    private function pair(string $driver): array
    {
        if ('memory' === $driver) {
            $store = new InMemoryStore();

            return [$store, $store];
        }
        if ('json' === $driver) {
            return [new JsonFileStore($this->dir), new JsonFileStore($this->dir)];
        }

        $config = ['driver' => 'pdo_sqlite', 'path' => $this->dir.'/rules.sqlite'];
        $first = new DbalStore(DriverManager::getConnection($config));
        $first->createSchema();

        return [$first, new DbalStore(DriverManager::getConnection($config))];
    }

    private static function pricing(int $percent): RuleSet
    {
        return RuleSet::create('pricing')->add(
            Rule::create('discount')->when(Condition::field('vip')->isTrue())
                ->then(Action::create('discount', ['percent' => $percent])),
            Rule::create('approval')->when(Condition::field('review')->isTrue())
                ->then(Action::create('approve')),
        );
    }

    #[DataProvider('stores')]
    public function testPublicationRollbackAndReplay(string $driver): void
    {
        [$a, $b] = $this->pair($driver);
        $repo = new RuleRepository($a);
        $reader = new RuleRepository($b);
        self::assertNull($reader->find('pricing'));
        self::assertSame(0, $repo->revision('pricing'));
        $edit = $repo->save(self::pricing(10), 0, 'editor', 'Initial draft');
        self::assertSame(1, $edit->revision);
        self::assertNull($reader->find('pricing'));
        self::assertEquals(self::pricing(10), $reader->draft('pricing'));
        $v1 = $repo->publish('pricing', 1, 'lead', 'Approved');
        self::assertSame(1, $v1->version);
        self::assertNull($reader->draft('pricing'));
        self::assertEquals(self::pricing(10), $reader->find('pricing'));

        $repo->save(self::pricing(20), 2, 'editor', 'Raise discount');
        self::assertEquals(self::pricing(10), $reader->find('pricing'));
        $repo->publish('pricing', 3, 'lead', 'Launch');
        $order = ['vip' => true, 'review' => true];
        $decision = $reader->evaluate('pricing', $order, trace: true);
        self::assertSame(2, $decision->version);
        self::assertSame(['discount', 'approval'], $decision->decision->matchedRules());
        self::assertSame(20, $decision->decision->actions()[0]->parameters['percent']);
        self::assertSame([['op' => 'replace', 'path' => '/rules/0/actions/0/parameters/percent', 'value' => 20]], $reader->diff('pricing', 1, 2));

        $repo->archive('pricing', 4, 'lead', 'Suspend');
        self::assertNull($reader->find('pricing'));
        self::assertEquals(self::pricing(20), $reader->find('pricing', 2));
        $rollback = $repo->rollback('pricing', 1, 5, 'lead', 'Restore');
        self::assertSame(3, $rollback->version);
        self::assertSame(1, $rollback->sourceVersion);
        self::assertSame([], $reader->diff('pricing', 1, 3));
        self::assertSame(10, $reader->evaluate('pricing', $order)->decision->actions()[0]->parameters['percent']);
        $replay = $reader->evaluate('pricing', $order, version: $decision->version, at: $decision->at);
        self::assertEquals($decision->decision->actions(), $replay->decision->actions());
        $entries = $reader->history('pricing');
        self::assertSame(range(1, 6), array_column($entries, 'revision'));
        self::assertSame([Change::Saved, Change::Published, Change::Saved, Change::Published, Change::Archived, Change::RolledBack], array_column($entries, 'change'));
        self::assertSame('editor', $entries[0]->actor);
        self::assertSame('Restore', $entries[5]->reason);
    }

    #[DataProvider('stores')]
    public function testStaleEditorsCannotPublishAnotherDraft(string $driver): void
    {
        [$a, $b] = $this->pair($driver);
        $repo = new RuleRepository($a);
        $writer = new RuleRepository($b);
        $repo->save(self::pricing(10), 0, 'a', 'First');
        $writer->save(self::pricing(20), 1, 'b', 'Edit');
        try {
            $repo->publish('pricing', 1, 'a', 'Stale');
            self::fail('A stale write succeeded.');
        } catch (RevisionConflict) {
            self::assertNull($repo->find('pricing'));
            self::assertCount(2, $repo->history('pricing'));
            self::assertEquals(self::pricing(20), $repo->draft('pricing'));
        }
        $repo->discardDraft('pricing', 2, 'a', 'Drop changes');
        self::assertNull($writer->draft('pricing'));
        $this->expectException(\LogicException::class);
        $writer->publish('pricing', 3, 'a', 'No draft');
    }

    #[DataProvider('stores')]
    public function testCurrentEngineValidatesExistingDraft(string $driver): void
    {
        [$a, $b] = $this->pair($driver);
        $repo = new RuleRepository($a);
        $repo->save(self::pricing(10), 0, 'admin', 'Initial draft');
        $locked = new RuleRepository($b, new RuleEngine(actions: ['approve']));
        try {
            $locked->publish('pricing', 1, 'admin', 'Restricted');
            self::fail('Invalid action was published.');
        } catch (\InvalidArgumentException) {
            self::assertSame(1, $repo->revision('pricing'));
            self::assertNull($repo->find('pricing'));
        }
    }
}
