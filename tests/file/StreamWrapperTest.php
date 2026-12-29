<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\file;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use yii\base\InvalidConfigException;
use yii\mongodb\file\StreamWrapper;
use yiiunit\extensions\mongodb\TestCase;

final class StreamWrapperTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $connection = $this->getConnection();
        if (in_array($connection->fileStreamProtocol, stream_get_wrappers())) {
            stream_wrapper_unregister($connection->fileStreamProtocol);
        }

        $this->dropFileCollection('fs');

        parent::tearDown();
    }

    // Tests :

    public function testCreateFromDownload(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $upload = $collection->createUpload();
        $document = $upload->addContent('test content')->complete();

        $document = $collection->findOne(['_id' => $document['_id']]);
        self::assertIsArray($document);
        $resource = $document['file']->toResource();
        $this->assertIsResource($resource);

        $this->assertEquals('test content', stream_get_contents($resource));
    }

    #[TestWith(['w'])]
    #[TestWith(['wb'])]
    public function testWriteResource(string $mode): void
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
        $resource = fopen($url, $mode);
        self::assertIsResource($resource);
        fwrite($resource, "begin\x00\xff");
        fwrite($resource, 'end');
        fclose($resource);

        $collection = $connection->getFileCollection();
        $document = $collection->findOne(['filename' => 'test.txt']);
        $this->assertNotEmpty($document);

        self::assertSame("begin\x00\xffend", $document['file']->toString());
    }

    public function testExplicitCollection(): void
    {
        $connection = $this->getConnection();
        $protocol = $connection->registerFileStreamWrapper(true);
        $collection = $connection->getFileCollection();
        $context = stream_context_create([$protocol => ['collection' => $collection]]);
        $stream = fopen("{$protocol}://example.fs?filename=explicit.txt", 'wb', false, $context);
        self::assertIsResource($stream);
        fwrite($stream, 'content');
        fclose($stream);

        $document = $collection->findOne(['filename' => 'explicit.txt']);
        self::assertIsArray($document);
        self::assertSame('content', $document['file']->toString());
    }

    #[TestWith(['r'])]
    #[TestWith(['rb'])]
    public function testReadResource(string $mode): void
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $collection = $connection->getFileCollection();
        $upload = $collection->createUpload();
        $document = $upload->addContent("test\x00\xffcontent")->complete();

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();

        $url = "gridfs://$databaseName.fs?_id=" . $document['_id'];
        $resource = fopen($url, $mode);

        self::assertIsResource($resource);
        self::assertSame("test\x00\xffcontent", stream_get_contents($resource));
        fclose($resource);
    }

    public function testSeek(): void
    {
        $connection = $this->getConnection();
        $this->mockApplication([
            'components' => [
                'mongodb' => $connection
            ],
        ]);

        $connection->registerFileStreamWrapper(true);
        $databaseName = $connection->getDefaultDatabaseName();

        $url = "gridfs://$databaseName.fs?filename=test.txt";
        $resource = fopen($url, 'wb');
        self::assertIsResource($resource);
        fwrite($resource, 'begin end');
        fclose($resource);

        $url = "gridfs://$databaseName.fs?filename=test.txt";
        $resource = fopen($url, 'rb');
        self::assertIsResource($resource);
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

    public function testUploadContextAndSeeking(): void
    {
        $db = $this->getConnection();
        $protocol = $db->registerFileStreamWrapper(true);
        $db->registerFileStreamWrapper(true);
        $url = $protocol . '://' . $db->getDefaultDatabaseName() . '.fs?filename=stream.bin';
        $upload = $db->getFileCollection()->createUpload(['filename' => 'stream.bin', 'chunkSize' => 3]);
        $writer = new StreamWrapper(['context' => stream_context_create([$protocol => ['upload' => $upload]])]);
        $path = '';
        self::assertTrue($writer->stream_open($url, 'w', STREAM_USE_PATH, $path));
        self::assertSame($url, $path);
        self::assertFalse($writer->stream_seek(0));
        self::assertFalse($writer->stream_read(1));
        self::assertSame(7, $writer->stream_write('abcdefg'));
        self::assertSame(7, $writer->stream_stat()['size']);
        $writer->stream_close();
        $reader = new StreamWrapper(['context' => stream_context_create([$protocol => ['db' => $db]])]);
        self::assertFalse($reader->stream_open($url, 'a', 0, $path));
        self::assertFalse($reader->stream_open(explode('?', $url)[0], 'r', 0, $path));
        self::assertTrue($reader->stream_open($url, 'r', 0, $path));
        self::assertFalse($reader->stream_write('x'));
        self::assertFalse($reader->stream_seek(-1));
        self::assertFalse($reader->stream_seek(-8, SEEK_END));
        self::assertFalse($reader->stream_seek(-2, SEEK_CUR));
        self::assertFalse($reader->stream_seek(0, 999));
        self::assertTrue($reader->stream_seek(2, SEEK_CUR));
        self::assertSame('cdefg', $reader->stream_read(10));
        self::assertSame(7, $reader->stream_tell());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidContexts(): iterable
    {
        yield 'malformed' => ['broken', 'r', 'db'];
        yield 'upload' => ['gridfs://test.fs', 'w', 'upload'];
        yield 'download' => ['gridfs://test.fs', 'r', 'download'];
        yield 'collection' => ['gridfs://test.fs', 'r', 'collection'];
        yield 'missing' => ['gridfs://test.fs?filename=unknown', 'r', 'missing'];
    }

    #[DataProvider('invalidContexts')]
    public function testInvalidContext(string $url, string $mode, string $option): void
    {
        $options = [$option => 'invalid'] + ['collection' => $this->getConnection()->getFileCollection()];
        $wrapper = new StreamWrapper(['context' => stream_context_create(['gridfs' => $options])]);
        $path = '';
        $this->expectException(InvalidConfigException::class);
        $wrapper->stream_open($url, $mode, 0, $path);
    }
}
