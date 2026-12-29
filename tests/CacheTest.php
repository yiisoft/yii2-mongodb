<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\Depends;
use Yii;
use yii\mongodb\Cache;

final class CacheTest extends TestCase
{
    /**
     * @var string test cache collection name.
     */
    protected static string $cacheCollection = '_test_cache';

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection(static::$cacheCollection);
        parent::tearDown();
    }

    /**
     * Creates test cache instance.
     * @return Cache cache instance.
     */
    protected function createCache(): Cache
    {
        return Yii::createObject([
            'class' => Cache::class,
            'db' => $this->getConnection(),
            'cacheCollection' => static::$cacheCollection,
            'gcProbability' => 0,
        ]);
    }

    // Tests:

    public function testSet(): void
    {
        $cache = $this->createCache();

        $key = 'test_key';
        $value = 'test_value';
        $this->assertTrue($cache->set($key, $value), 'Unable to set value!');
        $this->assertEquals($value, $cache->get($key), 'Unable to set value correctly!');

        $newValue = 'test_new_value';
        $this->assertTrue($cache->set($key, $newValue), 'Unable to update value!');
        $this->assertEquals($newValue, $cache->get($key), 'Unable to update value correctly!');
    }

    public function testAdd(): void
    {
        $cache = $this->createCache();

        $key = 'test_key';
        $value = 'test_value';
        $this->assertTrue($cache->add($key, $value), 'Unable to add value!');
        $this->assertEquals($value, $cache->get($key), 'Unable to add value correctly!');

        $newValue = 'test_new_value';
        $this->assertTrue($cache->add($key, $newValue), 'Unable to re-add value!');
        $this->assertEquals($value, $cache->get($key), 'Original value is lost!');
    }

    #[Depends('testSet')]
    public function testDelete(): void
    {
        $cache = $this->createCache();

        $key = 'test_key';
        $value = 'test_value';
        $cache->set($key, $value);

        $this->assertTrue($cache->delete($key), 'Unable to delete key!');
        $this->assertEquals(false, $cache->get($key), 'Value is not deleted!');
    }

    #[Depends('testSet')]
    public function testFlush(): void
    {
        $cache = $this->createCache();

        $cache->set('key1', 'value1');
        $cache->set('key2', 'value2');

        $this->assertTrue($cache->flush(), 'Unable to flush cache!');

        $collection = $this->getConnection()->getCollection($cache->cacheCollection);
        $rows = $this->findAll($collection);
        $this->assertCount(0, $rows, 'Unable to flush records!');
    }

    #[Depends('testSet')]
    public function testGc(): void
    {
        $cache = $this->createCache();

        $cache->set('key1', 'value1');
        $cache->set('key2', 'value2');

        $collection = $this->getConnection()->getCollection($cache->cacheCollection);

        list($row) = $this->findAll($collection);
        $collection->update(['_id' => $row['_id']], ['expire' => time() - 10]);

        $cache->gc(true);

        $rows = $this->findAll($collection);
        $this->assertCount(1, $rows, 'Unable to collect garbage!');
    }

    #[Depends('testSet')]
    public function testGetExpired(): void
    {
        $cache = $this->createCache();

        $key = 'test_key';
        $value = 'test_value';
        $cache->set($key, $value);

        $collection = $this->getConnection()->getCollection($cache->cacheCollection);
        list($row) = $this->findAll($collection);
        $collection->update(['_id' => $row['_id']], ['expire' => time() - 10]);

        $this->assertEquals(false, $cache->get($key), 'Expired key value returned!');
    }

    public function testAddWithUniqueKeyAndExpiry(): void
    {
        $cache = $this->createCache();
        $collection = $this->getConnection()->getCollection($cache->cacheCollection);
        $collection->createIndex(['id' => 1], ['unique' => true]);
        self::assertTrue($cache->add('key', 'first', 60));
        self::assertFalse($cache->add('key', 'second', 60));
        self::assertSame('first', $cache->get('key'));
        $collection->update([], ['expire' => time() - 1]);
        self::assertFalse($cache->get('key'));
    }
}
