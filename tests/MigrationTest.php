<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\Depends;
use MongoDB\BSON\ObjectID;
use yii\di\Instance;
use yii\mongodb\Connection;

final class MigrationTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection('customer');
        parent::tearDown();
    }

    /**
     * @return Migration migration instance.
     */
    protected function createMigration(): Migration
    {
        return new Migration(['db' => $this->getConnection()]);
    }

    // Tests :

    public function testCollectionOperations(): void
    {
        $migration = $this->createMigration();

        $migration->createCollection('customer');
        $this->assertNotEmpty($this->getConnection()->getDatabase()->listCollections(['name' => 'customer']));

        $migration->dropCollection('customer');
        $this->assertEmpty($this->getConnection()->getDatabase()->listCollections(['name' => 'customer']));
    }

    public function testIndexOperations(): void
    {
        $migration = $this->createMigration();

        $migration->createIndexes('customer', [
            ['key' => 'name']
        ]);
        $this->assertCount(2, $this->getConnection()->getCollection('customer')->listIndexes());

        $migration->dropIndexes('customer', '*');
        $this->assertCount(1, $this->getConnection()->getCollection('customer')->listIndexes());

        $migration->createIndex('customer', ['name']);
        $this->assertCount(2, $this->getConnection()->getCollection('customer')->listIndexes());

        $migration->dropIndex('customer', ['name']);
        $this->assertCount(1, $this->getConnection()->getCollection('customer')->listIndexes());

        $migration->createIndex('customer', ['name']);
        $migration->dropAllIndexes('customer');
        $this->assertCount(1, $this->getConnection()->getCollection('customer')->listIndexes());
    }

    public function testDataOperations(): void
    {
        $migration = $this->createMigration();

        $id = $migration->insert('customer', ['name' => 'John Doe']);
        self::assertInstanceOf(ObjectID::class, $id);

        $migration->update('customer', ['_id' => $id], ['name' => 'new name']);
        [$row] = $this->findAll($this->getConnection()->getCollection('customer'));
        $this->assertEquals('new name', $row['name']);

        $migration->save('customer', ['_id' => $id, 'name' => 'save']);
        [$row] = $this->findAll($this->getConnection()->getCollection('customer'));
        $this->assertEquals('save', $row['name']);

        $rows = $migration->batchInsert('customer', [
            ['name' => 'customer 1'],
            ['name' => 'customer 2'],
        ]);
        $this->assertCount(2, $rows);

        $this->assertEquals(3, $migration->remove('customer', []));
    }

    #[Depends('testCollectionOperations')]
    public function testCommandOutput(): void
    {
        $migration = $this->createMigration();

        $migration->compact = false;
        $migration->createCollection('customer');
        $this->assertCount(2, $migration->logs);

        $migration->compact = true;
        $migration->logs = [];
        $migration->dropCollection('customer');
        $this->assertEmpty($migration->logs);
    }

    public function testQualifiedCollectionOutput(): void
    {
        $migration = new class(['db' => $this->getConnection()]) extends \yii\mongodb\Migration {
            public function up(): bool
            {
                $db = Instance::ensure($this->db, Connection::class);
                $this->createCollection([$db->getDefaultDatabaseName(), 'customer']);
                return true;
            }

            public function down(): bool
            {
                $this->dropCollection('customer');
                return true;
            }
        };
        $migration->compact = false;
        $database = $this->getConnection()->getDefaultDatabaseName();
        $this->expectOutputRegex('/' . preg_quote($database, '/') . '\.customer.*done/s');
        $migration->up();
        self::assertSame(0, $this->getConnection()->getCollection('customer')->count());
    }

    public function testNestedMigrationLogging(): void
    {
        $db = $this->getConnection(false, false);
        $migration = new Migration(['db' => $db, 'compact' => false]);
        $db->on($db::EVENT_AFTER_OPEN, static function () use ($migration): void {
            $migration->insert('customer', ['name' => 'bootstrap']);
        });
        $migration->insert('customer', ['name' => 'regular']);
        self::assertSame(2, $db->getCollection('customer')->count());
        self::assertCount(4, $migration->logs);
        self::assertStringContainsString('done', $migration->logs[2]);
        self::assertStringContainsString('done', $migration->logs[3]);
    }
}

/**
 * Migration is mock of [[\yii\mongodb\Migration]] used for the unit tests.
 */
class Migration extends \yii\mongodb\Migration
{
    /**
     * @var array<array-key, mixed> list of log messages
     */
    public array $logs = [];


    /**
     * {@inheritdoc}
     */
    public function up(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function down(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function log($string): void
    {
        $this->logs[] = $string;
    }
}
