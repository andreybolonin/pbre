<?php

declare(strict_types=1);

namespace Pbre\Tests\Bridge\Symfony;

use Doctrine\DBAL\DriverManager;
use Pbre\Action;
use Pbre\Bridge\Symfony\CachedStore;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleRepository;
use Pbre\Storage\DbalStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CachedStoreTest extends TestCase
{
    public function testRolledBackPublicationCannotLeakIntoCache(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalStore($connection);
        $store->createSchema();
        $pool = new ArrayAdapter();
        $repository = new RuleRepository(new CachedStore($store, $pool, 'test', $connection));
        $rule = Rule::create('approval')->when(Condition::field('new')->isTrue())->then(Action::create('review'));

        $connection->beginTransaction();
        $repository->save($rule, 0, 'editor', 'Draft');
        $repository->publish('approval', 1, 'editor', 'First version');
        self::assertNotNull($repository->find('approval', 1));
        $connection->rollBack();
        self::assertNull($repository->find('approval', 1));

        $repository->save($rule, 0, 'editor', 'Draft');
        self::assertNotNull($repository->draft('approval'));
        self::assertNull($repository->find('approval'));
        $repository->publish('approval', 1, 'editor', 'First version');
        self::assertNotNull($repository->find('approval'));
        self::assertSame([], array_filter($pool->getValues()));
        self::assertEquals($rule, $repository->find('approval', 1));
        self::assertCount(1, array_filter($pool->getValues()));
        self::assertEquals($rule, $repository->find('approval', 1));
    }
}
