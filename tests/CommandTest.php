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
use yii\base\InvalidArgumentException;
use yii\helpers\ArrayHelper;
use yii\mongodb\Exception;

final class CommandTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection('customer');
        parent::tearDown();
    }

    public function testCreateCollection(): void
    {
        $command = $this->getConnection()->createCommand();
        $this->assertTrue($command->createCollection('customer'));
    }

    #[Depends('testCreateCollection')]
    public function testDropCollection(): void
    {
        $command = $this->getConnection()->createCommand();
        $command->createCollection('customer');
        $this->assertTrue($command->dropCollection('customer'));
    }

    public function testCount(): void
    {
        $command = $this->getConnection()->createCommand();
        $this->assertEquals(0, $command->count('customer'));
    }

    public function testCreateIndexes(): void
    {
        $command = $this->getConnection()->createCommand();
        $this->assertTrue($command->createIndexes('customer', [
            [
                'key' => ['name' => +1],
            ],
            [
                'key' => ['email'],
            ],
            [
                'key' => 'address',
            ],
        ]));
    }

    #[Depends('testCreateIndexes')]
    public function testListIndexes(): void
    {
        $command = $this->getConnection()->createCommand();
        $command->createIndexes('customer', [
            [
                'key' => ['name' => +1],
                'name' => 'asc_index'
            ],
        ]);

        $result = $command->listIndexes('customer');
        $this->assertEquals('_id_', $result[0]['name']);
        $this->assertEquals('asc_index', $result[1]['name']);
    }

    #[Depends('testCreateIndexes')]
    public function testDropIndexes(): void
    {
        $command = $this->getConnection()->createCommand();
        $command->createIndexes('customer', [
            [
                'key' => ['name' => +1],
                'name' => 'asc_index'
            ],
            [
                'key' => ['name' => -1],
                'name' => 'desc_index'
            ],
        ]);

        $result = $command->dropIndexes('customer', 'asc_index');
        $this->assertEquals(3, $result['nIndexesWas']);

        $result = $command->dropIndexes('customer', '*');
        $this->assertEquals(2, $result['nIndexesWas']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('index not found with name');
        $command->dropIndexes('customer', 'desc_index');
    }

    public function testInsert(): void
    {
        $command = $this->getConnection()->createCommand();
        $insertedId = $command->insert('customer', ['name' => 'John']);
        self::assertInstanceOf(ObjectID::class, $insertedId);
    }

    #[Depends('testInsert')]
    public function testBatchInsert(): void
    {
        $command = $this->getConnection()->createCommand();
        $insertedIds = $command->batchInsert('customer', [
            ['name' => 'John'],
            ['name' => 'Sara'],
        ]);
        self::assertIsArray($insertedIds);
        self::assertInstanceOf(ObjectID::class, $insertedIds[0]);
        self::assertInstanceOf(ObjectID::class, $insertedIds[1]);
    }

    #[Depends('testInsert')]
    public function testUpdate(): void
    {
        $connection = $this->getConnection();

        $newRecordId = $connection->createCommand()->insert('customer', ['name' => 'John']);

        $result = $connection->createCommand()->update('customer', ['_id' => $newRecordId], ['name' => 'Mike']);

        $this->assertEquals(1, $result->getModifiedCount());
    }

    #[Depends('testInsert')]
    public function testDelete(): void
    {
        $connection = $this->getConnection();

        $newRecordId = $connection->createCommand()->insert('customer', ['name' => 'John']);

        $result = $connection->createCommand()->delete('customer', ['_id' => $newRecordId]);

        $this->assertEquals(1, $result->getDeletedCount());
    }

    #[Depends('testInsert')]
    public function testFind(): void
    {
        $connection = $this->getConnection();

        $connection->createCommand()->insert('customer', ['name' => 'John']);

        $cursor = $connection->createCommand()->find('customer', []);
        $rows = $cursor->toArray();
        $this->assertCount(1, $rows);
        $this->assertEquals('John', $rows[0]['name']);
    }

    public function testFindWithEmptyCollectionName(): void
    {
        $command = $this->getConnection()->createCommand();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Collection name cannot be empty.');
        $command->find('', []);
    }

    public function testFindWithZeroCollectionName(): void
    {
        $connection = $this->getConnection();

        try {
            $connection->getCollection('0')->insert(['name' => 'John']);

            $this->assertCount(1, $connection->getCollection('0')->find()->toArray());
            $this->assertCount(1, $connection->createCommand()->find('0', [])->toArray());
        } finally {
            $this->dropCollection('0');
        }
    }

    #[Depends('testBatchInsert')]
    public function testFindAndModify(): void
    {
        $connection = $this->getConnection();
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
        $command = $connection->createCommand();
        $command->batchInsert('customer', $rows);

        // increment field
        $result = $connection->createCommand()->findAndModify('customer', ['name' => 'customer 1'], ['$inc' => ['status' => 1]]);
        self::assertIsArray($result);
        $this->assertEquals('customer 1', $result['name']);
        $this->assertEquals(1, $result['status']);

        $cursor = $connection->createCommand()->find('customer', ['name' => 'customer 1']);
        $newResult = current($cursor->toArray());
        $this->assertEquals(2, $newResult['status']);

        // $set and return modified document
        $result = $connection->createCommand()->findAndModify(
            'customer',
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
        $result = $connection->createCommand()->findAndModify(
            'customer',
            ['name' => 'customer 2'],
            $data,
            ['new' => true]
        );
        self::assertIsArray($result);
        $this->assertEquals('customer 3', $result['name']);
        $this->assertEquals('Minsk', $result['city']);
        $this->assertNotTrue(isset($result['status']));

        // Test exceptions
        $this->expectException(Exception::class);
        $connection->createCommand()->findAndModify('customer', ['name' => 'customer 1'], ['$wrongOperator' => ['status' => 1]]);
    }

    #[Depends('testBatchInsert')]
    public function testAggregate(): void
    {
        $connection = $this->getConnection();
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
        $command = $connection->createCommand();
        $command->batchInsert('customer', $rows);

        $pipelines = [
            [
                '$match' => ['status' => 1]
            ],
            [
                '$group' => [
                    '_id' => '1',
                    'total' => [
                        '$sum' => '$amount'
                    ],
                ]
            ]
        ];
        $result = $connection->createCommand()->aggregate('customer', $pipelines);

        self::assertIsArray($result);
        $this->assertEquals(['_id' => '1', 'total' => 300], $result[0]);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/228
     */
    #[Depends('testAggregate')]
    public function testAggregateCursor(): void
    {
        $connection = $this->getConnection();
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
                'name' => 'customer 3',
                'status' => 1,
                'amount' => 100,
            ],
            [
                'name' => 'customer 4',
                'status' => 1,
                'amount' => 200,
            ],
        ];
        $command = $connection->createCommand();
        $command->batchInsert('customer', $rows);

        $pipelines = [
            [
                '$match' => ['status' => 1]
            ],
            [
                '$group' => [
                    '_id' => '1',
                    'total' => [
                        '$sum' => '$amount'
                    ],
                ]
            ]
        ];
        $result = $connection->createCommand()->aggregate('customer', $pipelines, ['cursor' => ['batchSize' => 2]]);
        self::assertInstanceOf(Cursor::class, $result);

        $this->assertEquals(['_id' => '1', 'total' => 600], $result->toArray()[0]);
    }

    #[Depends('testFind')]
    public function testExplain(): void
    {
        $connection = $this->getConnection();

        $connection->createCommand()->insert('customer', ['name' => 'John']);

        $result = $connection->createCommand()->explain('customer', [
            'filter' => [
                'name' => 'John'
            ],
        ]);

        $this->assertArrayHasKey('queryPlanner', $result);
        $this->assertArrayHasKey('executionStats', $result);
    }

    #[Depends('testCreateCollection')]
    public function testListCollections(): void
    {
        $connection = $this->getConnection();

        $connection->createCommand()->createCollection('customer');

        $collections = $connection->createCommand()->listCollections();
        $collectionNames = ArrayHelper::getColumn($collections, 'name');
        $this->assertContains('customer', $collectionNames);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/168
     */
    #[Depends('testUpdate')]
    #[Depends('testCount')]
    public function testUpdateUpsert(): void
    {
        $connection = $this->getConnection();

        $connection->createCommand()->insert('customer', ['name' => 'John']);

        $result = $connection->createCommand()
            ->update('customer', ['name' => 'Mike'], ['name' => 'Jack']);

        $this->assertEquals(0, $result->getModifiedCount());
        $this->assertEquals(0, $result->getUpsertedCount());
        $this->assertEquals(1, $connection->createCommand()->count('customer'));

        $result = $connection->createCommand()
            ->update('customer', ['name' => 'Mike'], ['name' => 'Jack'], ['upsert' => true]);

        $this->assertEquals(0, $result->getModifiedCount());
        $this->assertEquals(1, $result->getUpsertedCount());
        $this->assertEquals(2, $connection->createCommand()->count('customer'));
    }
}
