<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\extensions\mongodb\file;

use yii\base\InvalidConfigException;
use yiiunit\extensions\mongodb\TestCase;

class StreamWrapperTest extends TestCase
{
    protected function tearDown(): void
    {
        $connection = $this->getConnection();
        if (in_array($connection->fileStreamProtocol, stream_get_wrappers())) {
            stream_wrapper_unregister($connection->fileStreamProtocol);
        }

        $this->dropFileCollection('fs');
        $this->dropFileCollection('custom');

        parent::tearDown();
    }

    // Tests :

    public function testCreateFromDownload()
    {
        $collection = $this->getConnection()->getFileCollection();

        $upload = $collection->createUpload();
        $document = $upload->addContent('test content')->complete();

        $document = $collection->findOne(['_id' => $document['_id']]);
        $resource = $document['file']->toResource();
        $this->assertTrue(is_resource($resource));

        $this->assertEquals('test content', stream_get_contents($resource));
    }

    public function testWriteResource()
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();

        $url = "gridfs://{$databaseName}.fs?filename=test.txt";
        $resource = fopen($url, 'w');
        fwrite($resource, 'begin ');
        fwrite($resource, 'end');
        fclose($resource);

        $collection = $connection->getFileCollection();
        $document = $collection->findOne(['filename' => 'test.txt']);
        $this->assertNotEmpty($document);

        $this->assertEquals('begin end', $document['file']->toString());
    }

    public function testReadResource()
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $collection = $connection->getFileCollection();
        $upload = $collection->createUpload();
        $document = $upload->addContent('test content')->complete();

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();

        $url = "gridfs://{$databaseName}.fs?_id=" . $document['_id'];
        $resource = fopen($url, 'r');

        $this->assertEquals('test content', stream_get_contents($resource));
    }

    public function testSeek()
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();

        $url = "gridfs://{$databaseName}.fs?filename=test.txt";
        $resource = fopen($url, 'w');
        fwrite($resource, 'begin end');
        fclose($resource);

        $url = "gridfs://{$databaseName}.fs?filename=test.txt";
        $resource = fopen($url, 'r');
        $data = fgets($resource);

        fseek($resource, 0);
        $position = ftell($resource);
        $this->assertEquals(0, $position);

        fseek($resource, 2, SEEK_CUR);
        $position = ftell($resource);
        $this->assertEquals(2, $position);

        fseek($resource, 0, SEEK_END);
        $position = ftell($resource);
        $this->assertEquals(9, $position);
    }

    public function testWriteResourceWithCollectionOption(): void
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();
        $collection = $connection->getFileCollection('custom');
        $context = stream_context_create([
            $connection->fileStreamProtocol => ['collection' => $collection],
        ]);

        $url = "gridfs://{$databaseName}.fs?filename=test.txt";
        $resource = fopen($url, 'w', false, $context);
        $this->assertIsResource($resource);
        fwrite($resource, 'custom content');
        fclose($resource);

        $document = $collection->findOne(['filename' => 'test.txt']);
        $this->assertNotEmpty($document);
        $this->assertEquals('custom content', $document['file']->toString());
        $this->assertEmpty($connection->getFileCollection()->findOne(['filename' => 'test.txt']));
    }

    public function testReadResourceWithCollectionOption(): void
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $collection = $connection->getFileCollection('custom');
        $document = $collection->createUpload()->addContent('custom content')->complete();

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();
        $context = stream_context_create([
            $connection->fileStreamProtocol => ['collection' => $collection],
        ]);

        $url = "gridfs://{$databaseName}.fs?_id=" . $document['_id'];
        $resource = fopen($url, 'r', false, $context);
        $this->assertIsResource($resource);

        $this->assertEquals('custom content', stream_get_contents($resource));
    }

    public function testInvalidCollectionOption(): void
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();
        $context = stream_context_create([
            $connection->fileStreamProtocol => ['collection' => 'not-a-collection'],
        ]);

        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('"collection" context option should be an instance of');

        fopen("gridfs://{$databaseName}.fs?filename=test.txt", 'r', false, $context);
    }
}
