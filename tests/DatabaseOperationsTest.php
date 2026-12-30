<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use DomainException;
use MongoDB\BSON\Javascript;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\Unserializable;
use MongoDB\Driver\Exception\BulkWriteException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stringable;
use yii\base\InvalidArgumentException;
use yii\base\InvalidConfigException;
use yii\base\InvalidParamException;
use yii\mongodb\Connection;
use yii\mongodb\Exception;
use yii\mongodb\LogBuilder;
use yii\mongodb\Query;
use yii\mongodb\QueryBuilder;

final class DatabaseOperationsTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->dropCollection('inventory');
        parent::tearDown();
    }

    public function testDatabaseDiscovery(): void
    {
        $db = $this->getConnection();
        $name = 'yii2_discovery_' . bin2hex(random_bytes(6));
        $db->setDefaultDatabaseName($name);
        $db->setQueryBuilder(QueryBuilder::class);
        $db->setLogBuilder(LogBuilder::class);
        $db->enableLogging = false;
        $db->execOptions(['query' => ['readPreference' => 'primary']]);
        $admin = $db->createCommand();
        self::assertSame([], $admin->listDatabases(['name' => $name]));
        $database = $db->getDatabase($name);
        try {
            $database->createCollection('inventory', ['validator' => [], 'indexOptionDefaults' => [], 'storageEngine' => []]);
            self::assertSame([$name], array_column($admin->listDatabases(['name' => $name], ['nameOnly' => true]), 'name'));
            self::assertSame($db->getFileCollection(), $db->getFileCollection([$name]));
            self::assertSame($database->getFileCollection('icons'), $db->getFileCollection([$name, 'icons']));
            $db->execOptions([]);
            self::assertSame([], $db->globalExecOptions);
        } finally {
            $database->createCommand()->dropDatabase();
        }
        self::assertSame([], $admin->listDatabases(['name' => $name]));
    }

    public function testMissingDsn(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new Connection())->open();
    }

    public function testMissingDatabaseName(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new Connection(['dsn' => 'mongodb://localhost']))->getDefaultDatabaseName();
    }

    public function testBypassValidationForMaintenance(): void
    {
        $db = $this->getConnection();
        $db->getDatabase()->createCollection('inventory', ['validator' => ['stock' => ['$gte' => 0]]]);
        $items = $db->getCollection('inventory');
        $items->insert(['stock' => 1]);
        self::assertSame(1, $items->update([], ['stock' => -1], ['bypassDocumentValidation' => true]));
        self::assertSame(1, $items->remove(['stock' => -1], ['bypassDocumentValidation' => true]));
    }

    public function testDuplicateKeyPreservesDriverException(): void
    {
        $items = $this->getConnection()->getCollection('inventory');
        $items->insert(['_id' => 5]);
        try {
            $items->insert(['_id' => 5]);
            self::fail('Duplicate key accepted');
        } catch (Exception $e) {
            self::assertSame(11000, $e->getCode());
            self::assertSame('MongoDB Exception', $e->getName());
            self::assertInstanceOf(BulkWriteException::class, $e->getPrevious());
        }
    }

    public function testUnknownBatchOperation(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->getConnection()->createCommand([['type' => 'unknown']])->executeBatch('inventory');
    }

    public function testMissingIndexHint(): void
    {
        $db = $this->getConnection();
        $db->getCollection('inventory')->insert(['stock' => 1]);
        $this->expectException(Exception::class);
        (new Query())->from('inventory')->options(['hint' => 'missing_index'])->all($db);
    }

    public function testInvalidIndexOptions(): void
    {
        $db = $this->getConnection();
        $db->getCollection('inventory')->insert(['stock' => 1]);
        $this->expectException(Exception::class);
        $db->createCommand()->listIndexes('inventory', ['cursor' => ['batchSize' => -1]]);
    }

    public function testMissingIndexKey(): void
    {
        $this->expectException(InvalidParamException::class);
        $this->getConnection()->getCollection('inventory')->createIndexes([['unique' => true]]);
    }

    public function testSortedModifyAndFiltering(): void
    {
        $db = $this->getConnection();
        $items = $db->getCollection('inventory');
        $id = $items->insert(['stock' => 3, 'sku' => 'abc']);
        $items->insert(['stock' => 7, 'sku' => 'def']);
        $query = (new Query())->from('inventory')->orderBy(['stock' => SORT_DESC]);
        $row = $query->modify(['$inc' => ['stock' => -1]], ['new' => true], $db);
        self::assertIsArray($row);
        self::assertSame(6, $row['stock']);
        self::assertSame(1, $query->where(['regex', 'sku', '^a'])->count('*', $db));
        self::assertSame(1, $query->where(['not', '_id', (string) $id])->count('*', $db));
        self::assertSame(1, $query->where(['in', ['_id', 'sku'], [['_id' => (string) $id, 'sku' => 'abc']]])->count('*', $db));
        $key = new class((string) $id) implements Stringable {
            public function __construct(private string $id)
            {
            }

            public function __toString(): string
            {
                return $this->id;
            }
        };
        self::assertSame(1, $query->where(['_id' => $key])->count('*', $db));
        self::assertNull($query->where(['sku' => 'missing'])->sum('stock', $db));
    }

    public function testInvalidWhere(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Query())->from('inventory')->where('invalid')->all($this->getConnection());
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidConditions(): iterable
    {
        foreach (['not', 'between', 'in', 'regex', 'like', '>'] as $name) {
            yield $name => [[$name, 'stock']];
        }
        yield 'unknown' => [['unknown', 'stock', 1]];
        yield 'scalar' => ['stock'];
    }

    #[DataProvider('invalidConditions')]
    public function testMalformedCondition(mixed $condition): void
    {
        $this->expectException(InvalidParamException::class);
        $this->getConnection()->getQueryBuilder()->buildCondition($condition);
    }

    public function testLegacyJavascriptCommands(): void
    {
        $builder = $this->getConnection()->getQueryBuilder();
        $group = $builder->group('inventory', [], ['total' => 0], 'function(doc, out) { out.total += doc.stock; }', [
            'condition' => ['>', 'stock', 0],
            'keyf' => 'function(doc) { return {sku:doc.sku}; }',
            'finalize' => 'function(out) { return out; }',
        ]);
        self::assertInstanceOf(Javascript::class, $group['group']['$keyf']);
        self::assertInstanceOf(Javascript::class, $group['group']['finalize']);
        self::assertSame(['stock' => ['$gt' => 0]], $group['group']['cond']);
        $map = $builder->mapReduce('inventory', 'function() { emit(this.sku, this.stock); }', 'function(k, v) { return Array.sum(v); }', ['inline' => 1], [], ['limit' => 5]);
        self::assertSame(5, $map['limit']);
    }

    public function testUnacknowledgedInsertReturnsClientIds(): void
    {
        $db = $this->getConnection();
        $collection = $db->getCollection('inventory');
        $options = ['writeConcern' => 0];
        $id = $collection->insert(['sku' => 'a'], [], $options);
        self::assertInstanceOf(ObjectId::class, $id);
        $rows = $collection->batchInsert([['sku' => 'b'], ['sku' => 'c']], [], $options);
        self::assertSame(3, $collection->count(['_id' => [$id, $rows[0]['_id'], $rows[1]['_id']]]));
    }

    public function testRawLogicalOperator(): void
    {
        $db = $this->getConnection();
        $collection = $db->getCollection('inventory');
        $collection->batchInsert([['qty' => 1], ['qty' => 2]]);
        $condition = $db->getQueryBuilder()->buildOrCondition('$nor', [['qty' => 1]]);
        $query = new Query(['options' => null]);
        self::assertSame([2], $query->from('inventory')->addOptions(['batchSize' => 1])->where($condition)->select(['qty'])->column($db));
    }

    public function testUnexpectedDistinctResponse(): void
    {
        $db = $this->getConnection();
        $db->getCollection('inventory')->insert(['qty' => 1]);
        $db->typeMap['array'] = 'object';
        self::assertSame([], (new Query())->from('inventory')->distinct('qty', $db));
    }

    public function testCursorHydrationFailure(): void
    {
        $db = $this->getConnection();
        $db->getCollection('inventory')->insert(['qty' => -1]);
        $typeMap = $db->typeMap;
        $db->typeMap['root'] = StockRow::class;
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Negative stock');
        try {
            (new Query())->from('inventory')->all($db);
        } finally {
            $db->typeMap = $typeMap;
        }
    }
}

final class StockRow implements Unserializable
{
    /** @param array<string, mixed> $data */
    public function bsonUnserialize(array $data): void
    {
        if ($data['qty'] < 0) {
            throw new DomainException('Negative stock');
        }
    }
}
