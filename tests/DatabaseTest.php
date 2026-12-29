<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use yii\base\InvalidArgumentException;
use yii\mongodb\Collection;
use yii\mongodb\Command;
use yii\mongodb\file\Collection as FileCollection;

final class DatabaseTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection('customer');
        $this->dropFileCollection('testfs');
        parent::tearDown();
    }

    // Tests :

    public function testGetCollection(): void
    {
        $database = $this->getConnection()->getDatabase();

        $collection = $database->getCollection('customer');
        self::assertSame(Collection::class, $collection::class);
        $this->assertSame($database, $collection->database);

        $collection2 = $database->getCollection('customer');
        $this->assertSame($collection, $collection2);

        $collectionRefreshed = $database->getCollection('customer', true);
        $this->assertNotSame($collection, $collectionRefreshed);
    }

    public function testGetCollectionWithEmptyName(): void
    {
        $database = $this->getConnection()->getDatabase();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Collection name cannot be empty.');
        $database->getCollection('');
    }

    public function testGetFileCollection(): void
    {
        $database = $this->getConnection()->getDatabase();

        $collection = $database->getFileCollection('testfs');
        self::assertSame(FileCollection::class, $collection::class);
        $this->assertSame($database, $collection->database);

        $collection2 = $database->getFileCollection('testfs');
        $this->assertSame($collection, $collection2);

        $collectionRefreshed = $database->getFileCollection('testfs', true);
        $this->assertNotSame($collection, $collectionRefreshed);
    }

    public function testCreateCommand(): void
    {
        $database = $this->getConnection()->getDatabase();

        $command = $database->createCommand();
        self::assertSame(Command::class, $command::class);
        $this->assertEquals($database->name, $command->databaseName);
    }

    public function testCreateCollection(): void
    {
        $database = $this->getConnection()->getDatabase();
        $this->assertTrue($database->createCollection('customer'));
    }
}
