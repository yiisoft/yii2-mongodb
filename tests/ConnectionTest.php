<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use yii\mongodb\Collection;
use yii\mongodb\Command;
use yii\mongodb\file\Collection as FileCollection;
use yii\mongodb\Connection;
use yii\mongodb\Database;
use yii\mongodb\QueryBuilder;
use yii\mongodb\Exception;

final class ConnectionTest extends TestCase
{
    public function testConstruct(): void
    {
        $connection = $this->getConnection(false);
        $params = $this->mongoDbConfig;

        $connection->open();

        $this->assertEquals($params['dsn'], $connection->dsn);
        $this->assertEquals($params['options'], $connection->options);
        $this->assertEquals($params['driverOptions'], $connection->driverOptions);
    }

    public function testOpenClose(): void
    {
        $connection = $this->getConnection(false, false);

        $this->assertFalse($connection->isActive);
        $this->assertEquals(null, $connection->manager);

        $connection->open();
        $this->assertTrue($connection->isActive);
        self::assertNotEmpty($connection->manager->getServers());

        $connection->close();
        $this->assertFalse($connection->isActive);
        $this->assertEquals(null, $connection->manager);

        $connection = new Connection();
        $connection->dsn = 'unknown::memory:';
        $this->expectException(Exception::class);
        $connection->open();
    }

    public function testGetDatabase(): void
    {
        $connection = $this->getConnection();

        $database = $connection->getDatabase($connection->defaultDatabaseName);
        self::assertSame(Database::class, $database::class);
        $this->assertSame($connection, $database->connection);
        $this->assertSame($connection->defaultDatabaseName, $database->name);

        $database2 = $connection->getDatabase($connection->defaultDatabaseName);
        $this->assertSame($database, $database2);

        $databaseRefreshed = $connection->getDatabase($connection->defaultDatabaseName, true);
        $this->assertNotSame($database, $databaseRefreshed);
    }

    /**
     * Data provider for [[testFetchDefaultDatabaseName()]]
     * @return array<array-key, mixed> test data
     */
    public static function dataProviderFetchDefaultDatabaseName(): array
    {
        return [
            [
                'mongodb://travis:test@localhost:27017/dbname',
                'dbname',
            ],
            [
                'mongodb://travis:test@localhost:27017/dbname?replicaSet=test&connectTimeoutMS=300000',
                'dbname',
            ],
        ];
    }

    /**
     * @param string $dsn
     * @param string $databaseName
     */
    #[DataProvider('dataProviderFetchDefaultDatabaseName')]
    public function testGetDefaultDatabaseName(string $dsn, string $databaseName): void
    {
        $connection = new Connection();
        $connection->dsn = $dsn;

        $connection->getDefaultDatabaseName();

        $this->assertEquals($databaseName, $connection->getDefaultDatabaseName());
    }

    #[Depends('testGetDatabase')]
    public function testGetDefaultDatabase(): void
    {
        $connection = new Connection();
        $connection->dsn = $this->mongoDbConfig['dsn'];
        $database = $connection->getDatabase();
        self::assertSame(Database::class, $database::class, 'Unable to determine default database from dsn!');
    }

    #[Depends('testGetDefaultDatabase')]
    public function testGetCollection(): void
    {
        $connection = $this->getConnection();

        $collection = $connection->getCollection('customer');
        self::assertSame(Collection::class, $collection::class);

        $collection2 = $connection->getCollection('customer');
        $this->assertSame($collection, $collection2);

        $collection2 = $connection->getCollection('customer', true);
        $this->assertNotSame($collection, $collection2);
    }

    #[Depends('testGetDefaultDatabase')]
    public function testGetFileCollection(): void
    {
        $connection = $this->getConnection();

        $collection = $connection->getFileCollection('testfs');
        self::assertSame(FileCollection::class, $collection::class);

        $collection2 = $connection->getFileCollection('testfs');
        $this->assertSame($collection, $collection2);

        $collection2 = $connection->getFileCollection('testfs', true);
        $this->assertNotSame($collection, $collection2);
    }

    public function testGetQueryBuilder(): void
    {
        $connection = $this->getConnection();

        self::assertSame(QueryBuilder::class, $connection->getQueryBuilder()::class);
    }

    public function testCreateCommand(): void
    {
        $connection = $this->getConnection();

        $command = $connection->createCommand();
        self::assertSame(Command::class, $command::class);
        $this->assertSame($connection, $command->db);
    }
}
