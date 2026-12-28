<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use yii\helpers\ArrayHelper;
use yii\helpers\FileHelper;
use yii\mongodb\Connection;
use yii\mongodb\Exception;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var array<string, mixed>|null */
    public static ?array $params = null;
    /**
     * @var array<array-key, mixed> Mongo connection configuration.
     */
    protected array $mongoDbConfig = [
        'dsn' => 'mongodb://localhost:27017',
        'defaultDatabaseName' => 'yii2test',
        'options' => [],
    ];
    /**
     * @var Connection|null Mongo connection instance.
     */
    protected ?Connection $mongodb = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('mongodb')) {
            $this->markTestSkipped('mongodb extension required.');
        }
        $config = self::getParam('mongodb');
        if (!empty($config)) {
            $this->mongoDbConfig = $config;
        }
    }

    #[\Override]
    protected function tearDown(): void
    {
        if ($this->mongodb) {
            $this->mongodb->close();
        }
        $this->destroyApplication();
        $this->removeTestFilePath();
        parent::tearDown();
    }

    /**
     * Returns a test configuration param from /data/config.php
     * @param  string $name params name
     * @param  mixed $default default value to use when param is not set.
     * @return mixed  the value of the configuration param
     */
    public static function getParam(string $name, mixed $default = null): mixed
    {
        if (static::$params === null) {
            static::$params = require(__DIR__ . '/data/config.php');
        }

        return static::$params[$name] ?? $default;
    }

    /**
     * Populates Yii::$app with a new application
     * The application will be destroyed on tearDown() automatically.
     * @param array<array-key, mixed> $config The application configuration, if needed
     * @param string $appClass name of the application class to create
     */
    protected function mockApplication(array $config = [], string $appClass = \yii\console\Application::class): void
    {
        new $appClass(ArrayHelper::merge([
            'id' => 'testapp',
            'basePath' => __DIR__,
            'vendorPath' => $this->getVendorPath(),
            'runtimePath' => dirname(__DIR__) . '/runtime',
        ], $config));
    }

    protected function getVendorPath(): string
    {
        $vendor = dirname(dirname(__DIR__)) . '/vendor';
        if (!is_dir($vendor)) {
            $vendor = dirname(dirname(dirname(dirname(__DIR__))));
        }
        return $vendor;
    }

    /**
     * Destroys application in Yii::$app by setting it to null.
     */
    protected function destroyApplication(): void
    {
        \yii\BaseYii::$app = null;
    }

    /**
     * @param  bool $reset whether to clean up the test database
     * @param  bool $open  whether to open test database
     * @return \yii\mongodb\Connection
     */
    public function getConnection(bool $reset = false, bool $open = true): Connection
    {
        if (!$reset && $this->mongodb) {
            return $this->mongodb;
        }
        $db = new Connection();
        $db->dsn = $this->mongoDbConfig['dsn'];
        if (isset($this->mongoDbConfig['defaultDatabaseName'])) {
            $db->defaultDatabaseName = $this->mongoDbConfig['defaultDatabaseName'];
        }
        if (isset($this->mongoDbConfig['options'])) {
            $db->options = $this->mongoDbConfig['options'];
        }
        $db->enableLogging = true;
        $db->enableProfiling = true;
        if ($open) {
            $db->open();
        }
        $this->mongodb = $db;

        return $db;
    }

    /**
     * Drops the specified collection.
     * @param string $name collection name.
     */
    protected function dropCollection(string $name): void
    {
        if ($this->mongodb) {
            try {
                $this->mongodb->createCommand()->dropCollection($name);
            } catch (Exception $e) {
                // shut down exception
            }
        }
    }

    /**
     * Drops the specified file collection.
     * @param string $name file collection name.
     */
    protected function dropFileCollection(string $name = 'fs'): void
    {
        if ($this->mongodb) {
            try {
                $this->mongodb->getFileCollection($name)->drop();
            } catch (Exception $e) {
                // shut down exception
            }
        }
    }

    /**
     * Finds all records in collection.
     * @param  \yii\mongodb\Collection $collection
     * @param  array<array-key, mixed>                   $condition
     * @param  array<array-key, mixed>                   $fields
     * @return array<array-key, mixed>                   rows
     */
    protected function findAll(\yii\mongodb\Collection $collection, array $condition = [], array $fields = []): array
    {
        $cursor = $collection->find($condition, $fields);
        $result = [];
        foreach ($cursor as $data) {
            $result[] = $data;
        }

        return $result;
    }

    /**
     * @return string test file path
     */
    protected function getTestFilePath(): string
    {
        return dirname(__DIR__) . '/runtime/test-tmp';
    }

    /**
     * Ensures test file path exists.
     * @return string test file path
     */
    protected function ensureTestFilePath(): string
    {
        $path = $this->getTestFilePath();
        FileHelper::createDirectory($path);
        return $path;
    }

    /**
     * Removes the test file path.
     */
    protected function removeTestFilePath(): void
    {
        $path = $this->getTestFilePath();
        FileHelper::removeDirectory($path);
    }

    /**
     * Invokes a inaccessible method
     * @param object $object
     * @param string $method
     * @param array<array-key, mixed> $args
     * @return mixed
     * @since 2.1.3
     */
    protected function invokeMethod(object $object, string $method, array $args = []): mixed
    {
        return (new \ReflectionMethod($object, $method))->invokeArgs($object, $args);
    }
}
