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
use MongoDB\Driver\Cursor;

final class CollectionTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection('customer');
        $this->dropCollection('mapReduceOut');
        parent::tearDown();
    }

    // Tests :

    public function testGetName(): void
    {
        $collectionName = 'customer';
        $collection = $this->getConnection()->getCollection($collectionName);
        $this->assertEquals($collectionName, $collection->name);
        $this->assertEquals($this->getConnection()->getDefaultDatabaseName() . '.' . $collectionName, $collection->getFullName());
    }

    public function testFind(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $cursor = $collection->find();
        self::assertInstanceOf(Cursor::class, $cursor);
    }

    public function testInsert(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->insert($data);
        self::assertInstanceOf(ObjectID::class, $id);
        $this->assertNotEmpty($id->__toString());
    }

    #[Depends('testInsert')]
    #[Depends('testFind')]
    public function testFindOne(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->insert($data);

        $row = $collection->findOne(['_id' => $id]);
        self::assertIsArray($row);
        $this->assertEquals($data['name'], $row['name']);

        $row = $collection->findOne(['_id' => 'unexisting-id']);
        $this->assertNull($row);
    }

    #[Depends('testInsert')]
    #[Depends('testFind')]
    public function testFindAll(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->insert($data);

        $cursor = $collection->find();
        $rows = [];
        foreach ($cursor as $row) {
            $rows[] = $row;
        }
        $this->assertEquals(1, count($rows));
        self::assertIsArray($rows[0]);
        $this->assertEquals($id, $rows[0]['_id']);
    }

    #[Depends('testFind')]
    public function testBatchInsert(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $rows = [
            [
                'name' => 'customer 1',
                'address' => 'customer 1 address',
            ],
            [
                'name' => 'customer 2',
                'address' => 'customer 2 address',
            ],
        ];
        $insertedRows = $collection->batchInsert($rows);
        self::assertInstanceOf(ObjectID::class, $insertedRows[0]['_id']);
        self::assertInstanceOf(ObjectID::class, $insertedRows[1]['_id']);
        $this->assertCount(count($rows), $collection->find()->toArray());
    }

    public function testSave(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->save($data);
        self::assertInstanceOf(ObjectID::class, $id);
        $this->assertNotEmpty($id->__toString());
    }

    #[Depends('testSave')]
    public function testUpdateBySave(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $newId = $collection->save($data);

        $data['_id'] = $newId;
        $updatedId = $collection->save($data);
        $this->assertEquals($newId, $updatedId, 'Unable to update data!');

        self::assertInstanceOf(ObjectID::class, $newId);
        $data['_id'] = $newId->__toString();
        $updatedId = $collection->save($data);
        $this->assertEquals($newId, $updatedId, 'Unable to updated data by string id!');
    }

    #[Depends('testFindAll')]
    public function testRemove(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->insert($data);

        $count = $collection->remove(['_id' => $id]);
        $this->assertEquals(1, $count);

        $rows = $this->findAll($collection);
        $this->assertEquals(0, count($rows));
    }

    #[Depends('testBatchInsert')]
    #[Depends('testRemove')]
    public function testRemoveComplexCondition(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $collection->batchInsert([
            [
                'name' => 'customer 1',
                'status' => 1,
            ],
            [
                'name' => 'customer 2',
                'status' => 2,
            ],
            [
                'name' => 'customer 3',
                'status' => 3,
            ],
        ]);

        $count = $collection->remove(['status' => [1, 3]]);
        $this->assertEquals(2, $count);

        $rows = $this->findAll($collection);
        $this->assertEquals(1, count($rows));
    }

    #[Depends('testFindAll')]
    public function testUpdate(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->insert($data);

        $newData = [
            'name' => 'new name'
        ];
        $count = $collection->update(['_id' => $id], $newData);
        $this->assertEquals(1, $count);

        list($row) = $this->findAll($collection);
        $this->assertEquals($newData['name'], $row['name']);
    }

    #[Depends('testBatchInsert')]
    public function testGroup(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $rows = [
            [
                'name' => 'customer 1',
                'address' => 'customer 1 address',
            ],
            [
                'name' => 'customer 2',
                'address' => 'customer 2 address',
            ],
        ];
        $collection->batchInsert($rows);

        $keys = ['address' => 1];
        $initial = ['items' => []];
        $reduce = 'function (obj, prev) { prev.items.push(obj.name); }';
        // MongoDB removed group in 4.2. The driver error must reach the caller.
        $this->expectException(\yii\mongodb\Exception::class);
        $this->expectExceptionCode(59); // CommandNotFound
        $collection->group($keys, $initial, $reduce);
    }

    public function testFindAndModify(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $rows = [
            [
                'name' => 'customer 1',
                'status' => 1,
                'amount' => 100,
            ],
            [
                'name' => 'customer 2',
                'status' => 1,
                'amount' => 200,
            ],
        ];
        $collection->batchInsert($rows);

        // increment field
        $result = $collection->findAndModify(['name' => 'customer 1'], ['$inc' => ['status' => 1]]);
        self::assertIsArray($result);
        $this->assertEquals('customer 1', $result['name']);
        $this->assertEquals(1, $result['status']);
        $newResult = $collection->findOne(['name' => 'customer 1']);
        self::assertIsArray($newResult);
        $this->assertEquals(2, $newResult['status']);

        // $set and return modified document
        $result = $collection->findAndModify(
            ['name' => 'customer 2'],
            ['$set' => ['status' => 2]],
            ['new' => true]
        );
        self::assertIsArray($result);
        $this->assertEquals('customer 2', $result['name']);
        $this->assertEquals(2, $result['status']);

        // Full update document
        $data = [
            'name' => 'customer 3',
            'city' => 'Minsk'
        ];
        $result = $collection->findAndModify(
            ['name' => 'customer 2'],
            $data,
            ['new' => true]
        );
        self::assertIsArray($result);
        $this->assertEquals('customer 3', $result['name']);
        $this->assertEquals('Minsk', $result['city']);
        $this->assertTrue(!isset($result['status']));

        // Test exceptions
        $this->expectException('\yii\mongodb\Exception');
        $collection->findAndModify(['name' => 'customer 1'], ['$wrongOperator' => ['status' => 1]]);
    }

    #[Depends('testBatchInsert')]
    public function testMapReduce(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $rows = [
            [
                'name' => 'customer 1',
                'status' => 1,
                'amount' => 100,
            ],
            [
                'name' => 'customer 2',
                'status' => 1,
                'amount' => 200,
            ],
            [
                'name' => 'customer 2',
                'status' => 2,
                'amount' => 400,
            ],
            [
                'name' => 'customer 2',
                'status' => 3,
                'amount' => 500,
            ],
        ];
        $collection->batchInsert($rows);

        $result = $collection->mapReduce(
            'function () {emit(this.status, this.amount)}',
            'function (key, values) {return Array.sum(values)}',
            'mapReduceOut',
            ['status' => ['$lt' => 3]]
        );
        $this->assertEquals('mapReduceOut', $result);

        $outputCollection = $this->getConnection()->getCollection($result);
        $rows = $this->findAll($outputCollection);
        $expectedRows = [
            [
                '_id' => 1,
                'value' => 300,
            ],
            [
                '_id' => 2,
                'value' => 400,
            ],
        ];
        self::assertEqualsCanonicalizing($expectedRows, $rows);
    }

    #[Depends('testMapReduce')]
    public function testMapReduceInline(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $rows = [
            [
                'name' => 'customer 1',
                'status' => 1,
                'amount' => 100,
            ],
            [
                'name' => 'customer 2',
                'status' => 1,
                'amount' => 200,
            ],
            [
                'name' => 'customer 2',
                'status' => 2,
                'amount' => 400,
            ],
            [
                'name' => 'customer 2',
                'status' => 3,
                'amount' => 500,
            ],
        ];
        $collection->batchInsert($rows);

        $result = $collection->mapReduce(
            'function () {emit(this.status, this.amount)}',
            'function (key, values) {return Array.sum(values)}',
            ['inline' => 1],
            ['status' => ['$lt' => 3]]
        );
        $expectedRows = [
            [
                '_id' => 1,
                'value' => 300,
            ],
            [
                '_id' => 2,
                'value' => 400,
            ],
        ];
        self::assertEqualsCanonicalizing($expectedRows, $result);
    }

    public function testCreateIndex(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $columns = [
            'name',
            'status' => SORT_DESC
        ];
        $this->assertTrue($collection->createIndex($columns));
        $indexInfo = $collection->listIndexes();
        $this->assertEquals(2, count($indexInfo));
    }

    #[Depends('testCreateIndex')]
    public function testDropIndex(): void
    {
        $collection = $this->getConnection()->getCollection('customer');

        $collection->createIndex('name');
        $this->assertTrue($collection->dropIndex('name'));
        $indexInfo = $collection->listIndexes();
        $this->assertEquals(1, count($indexInfo));

        $this->expectException('\yii\mongodb\Exception');
        $collection->dropIndex('name');
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/247
     */
    #[Depends('testDropIndex')]
    public function testDropIndexWithPlugin(): void
    {
        $collection = $this->getConnection()->getCollection('customer');

        $columns = [
            'name' => 'text'
        ];
        $collection->createIndex($columns);

        $this->assertTrue($collection->dropIndex($columns));
        $indexInfo = $collection->listIndexes();
        $this->assertEquals(1, count($indexInfo));
    }

    #[Depends('testCreateIndex')]
    public function testDropAllIndexes(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $collection->createIndex('name');
        $this->assertEquals(2, $collection->dropAllIndexes());
        $indexInfo = $collection->listIndexes();
        $this->assertEquals(1, count($indexInfo));
    }

    public function testCreateIndexes(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $columns = [
            ['key' => ['name']],
            ['key' => ['status' => SORT_DESC]]
        ];
        $this->assertTrue($collection->createIndexes($columns));
        $indexInfo = $collection->listIndexes();
        $this->assertEquals(3, count($indexInfo));
    }

    #[Depends('testCreateIndexes')]
    public function testDropIndexes(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $columns = [
            [
                'key' => ['name'],
                'name' => 'test_index'
            ],
            [
                'key' => ['status'],
                'name' => 'to_be_dropped'
            ],
        ];
        $collection->createIndexes($columns);

        $collection->dropIndexes('to_be_dropped');

        $indexInfo = $collection->listIndexes();
        $this->assertEquals(2, count($indexInfo));
    }

    #[Depends('testInsert')]
    #[Depends('testFind')]
    public function testFindByNotObjectId(): void
    {
        $collection = $this->getConnection()->getCollection('customer');

        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
        ];
        $id = $collection->insert($data);

        $cursor = $collection->find(['_id' => (string) $id]);
        self::assertInstanceOf(Cursor::class, $cursor);
        $row = current($cursor->toArray());
        $this->assertEquals($id, $row['_id']);

        $cursor = $collection->find(['_id' => 'fake']);
        self::assertInstanceOf(Cursor::class, $cursor);
        $this->assertCount(0, $cursor->toArray());
    }

    /**
     * @see https://github.com/yiisoft/yii2/issues/2548
     */
    #[Depends('testInsert')]
    public function testInsertMongoBin(): void
    {
        $collection = $this->getConnection()->getCollection('customer');

        $fileName = __FILE__;
        $contents = file_get_contents($fileName);
        self::assertIsString($contents);
        $data = [
            'name' => 'customer 1',
            'address' => 'customer 1 address',
            'binData' => new \MongoDB\BSON\Binary($contents, 2),
        ];
        $id = $collection->insert($data);
        self::assertInstanceOf(ObjectID::class, $id);
        $this->assertNotEmpty($id->__toString());
    }

    #[Depends('testBatchInsert')]
    public function testDistinct(): void
    {
        $collection = $this->getConnection()->getCollection('customer');

        $rows = [
            [
                'name' => 'customer 1',
                'status' => 1,
            ],
            [
                'name' => 'customer 1',
                'status' => 1,
            ],
            [
                'name' => 'customer 3',
                'status' => 2,
            ],
        ];
        $collection->batchInsert($rows);

        $rows = $collection->distinct('status');
        $this->assertFalse($rows === false);
        $this->assertCount(2, $rows);

        $rows = $collection->distinct('status', ['status' => 1]);
        $this->assertFalse($rows === false);
        $this->assertCount(1, $rows);
    }

    #[Depends('testInsert')]
    #[Depends('testFindOne')]
    public function testDocumentExists(): void
    {
        $name = uniqid('customer_', true);
        $collection = $this->getConnection()->getCollection('customer');
        $data = [
            'name' => $name,
            'address' => 'test address',
        ];
        $collection->insert($data);

        $this->assertTrue($collection->documentExists(['name' => $name]));
        $this->assertFalse($collection->documentExists(['name' => 'non-existing']));
    }
}
