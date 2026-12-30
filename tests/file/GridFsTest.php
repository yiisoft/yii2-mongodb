<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\file;

use MongoDB\BSON\Binary;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use UnexpectedValueException;
use yii\base\InvalidConfigException;
use yii\base\InvalidParamException;
use yii\base\ModelEvent;
use yii\db\StaleObjectException;
use yii\mongodb\Exception;
use yii\mongodb\file\ActiveRecord;
use yii\mongodb\file\Cursor;
use yii\mongodb\file\Download;
use yii\mongodb\file\Query;
use yii\web\UploadedFile;
use yiiunit\extensions\mongodb\TestCase;

final class GridFsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockApplication(['components' => ['mongodb' => $this->getConnection()]]);
    }

    protected function tearDown(): void
    {
        $this->dropFileCollection('attachment');
        parent::tearDown();
    }

    public function testMetadataOnlyInsert(): void
    {
        $record = new Attachment();
        $id = new ObjectId();
        $record->setAttribute('_id', $id);
        self::assertTrue($record->insert(false, []));
        self::assertEquals($id, $record->getPrimaryKey());
        self::assertSame(1, Attachment::getCollection()->count(['_id' => $id]));
    }

    /** @return iterable<string, array{string}> */
    public static function objectOperations(): iterable
    {
        foreach (['remove', 'toString', 'toStream'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('objectOperations')]
    public function testRejectsObjectTypeMap(string $operation): void
    {
        $db = $this->getConnection();
        $collection = Attachment::getCollection();
        $id = $collection->insertFileContent('contents', ['filename' => 'file.txt']);
        $map = $db->typeMap;
        $db->typeMap['root'] = 'object';
        $out = fopen('php://temp', 'w+b');
        self::assertIsResource($out);
        try {
            $row = $collection->find(['_id' => $id])->toArray()[0];
            self::assertInstanceOf(stdClass::class, $row);
            $download = new Download(['collection' => $collection, 'document' => $row]);
            self::assertSame('file.txt', $download->getFilename());
            $this->expectException(UnexpectedValueException::class);
            match ($operation) {
                'remove' => $collection->remove(['_id' => $id]),
                'toStream' => $download->toStream($out),
                default => $download->toString(),
            };
        } finally {
            fclose($out);
            $db->typeMap = $map;
        }
    }

    public function testCursorForwardsExtensionMethodsAndOptions(): void
    {
        $collection = Attachment::getCollection();
        $collection->insertFileContent('one');
        $inner = new class($collection, $collection->find()->getInnerIterator()) extends Cursor {
            public string $label;

            public function namespaceName(): string
            {
                return $this->collection->getFullName();
            }
        };
        $cursor = new Cursor($collection, $inner);
        $cursor->__set('label', 'files');
        self::assertSame('files', $inner->label);
        self::assertTrue($cursor->__isset('label'));
        self::assertSame('files', $cursor->__get('label'));
        self::assertSame($collection->getFullName(), $cursor->__call('namespaceName', []));
        $cursor->__unset('label');
        self::assertArrayNotHasKey('label', get_object_vars($inner));
        self::assertCount(1, $cursor->toArray());
    }

    public function testInvalidUploadChunkSize(): void
    {
        $upload = Attachment::getCollection()->createUpload(['chunkSize' => 0]);
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        try {
            $this->expectException(InvalidParamException::class);
            $upload->addStream($stream);
        } finally {
            fclose($stream);
        }
    }

    public function testUnreadableStreamDoesNotProduceTruncatedFile(): void
    {
        $upload = Attachment::getCollection()->createUpload();
        $stream = fopen($this->ensureTestFilePath() . '/write-only', 'wb');
        self::assertIsResource($stream);
        try {
            $this->expectException(InvalidParamException::class);
            @$upload->addStream($stream);
        } finally {
            fclose($stream);
        }
    }

    public function testMissingUploadSource(): void
    {
        $upload = Attachment::getCollection()->createUpload();
        $this->expectException(InvalidParamException::class);
        @$upload->addFile($this->ensureTestFilePath() . '/missing');
    }

    public function testDirectoryIsNotADownloadDestination(): void
    {
        $collection = Attachment::getCollection();
        $download = $collection->createDownload($collection->insertFileContent('contents'));
        $this->expectException(RuntimeException::class);
        @$download->toFile($this->ensureTestFilePath());
    }

    public function testUnavailableStreamWrapper(): void
    {
        $db = $this->getConnection();
        $db->fileStreamProtocol = 'testgridfs';
        $protocol = $db->registerFileStreamWrapper();
        $collection = Attachment::getCollection();
        $download = $collection->createDownload($collection->insertFileContent('contents'));
        stream_wrapper_unregister($protocol);
        $this->expectException(RuntimeException::class);
        @$download->toResource();
    }

    public function testLocalAndUploadedFiles(): void
    {
        $source = $this->ensureTestFilePath() . '/original.txt';
        $copy = $this->getTestFilePath() . '/copy.txt';
        $bytes = "abc\0def";
        file_put_contents($source, $bytes);
        foreach ([$source, new UploadedFile(['tempName' => $source, 'name' => 'input.txt'])] as $input) {
            $record = new Attachment();
            $record->setAttribute('file', $input);
            self::assertSame($bytes, $record->getFileContent());
            self::assertTrue($record->writeFile($copy));
            self::assertSame($bytes, file_get_contents($copy));
            $stream = $record->getFileResource();
            self::assertIsResource($stream);
            self::assertSame($bytes, stream_get_contents($stream));
            fclose($stream);
            self::assertTrue($record->insert(false));
            $download = Attachment::getCollection()->createDownload($record->getPrimaryKey());
            self::assertSame('original.txt', $download->getFilename());
            self::assertFalse($download->substr(1, -20));
            $download->write($copy);
            self::assertSame($bytes, file_get_contents($copy));
        }
        self::assertSame(2, (new Query())->from('attachment')->count());
        self::assertSame([], Attachment::find()->where(['filename' => 'missing'])->all());
    }

    public function testMissingDownload(): void
    {
        $download = Attachment::getCollection()->createDownload(new ObjectId());
        $this->expectException(InvalidConfigException::class);
        $download->getFilename();
    }

    public function testUploadedFormField(): void
    {
        $path = $this->ensureTestFilePath() . '/input';
        file_put_contents($path, 'uploaded');
        $files = $_FILES;
        UploadedFile::reset();
        try {
            $_FILES['attachment'] = ['name' => 'form.txt', 'tmp_name' => $path, 'type' => 'text/plain', 'size' => 8, 'error' => UPLOAD_ERR_OK];
            $collection = Attachment::getCollection();
            $id = $collection->insertUploads('attachment', ['version' => 1]);
            $download = $collection->createDownload($id);
            self::assertSame('form.txt', $download->getFilename());
            self::assertSame('uploaded', $download->toString());
            $this->expectException(Exception::class);
            $collection->insertUploads('missing');
        } finally {
            $_FILES = $files;
            UploadedFile::reset();
        }
    }

    public function testAbandonedUploadAndBatchedRemoval(): void
    {
        $collection = Attachment::getCollection();
        $upload = $collection->createUpload(['chunkSize' => 3]);
        $upload->addContent('abcdef');
        self::assertSame(2, $collection->getChunkCollection()->count());
        unset($upload);
        self::assertSame(0, $collection->getChunkCollection()->count());
        $files = $chunks = [];
        for ($i = 0; $i < 202; ++$i) {
            $id = new ObjectId();
            $files[] = ['_id' => $id, 'batch' => $i < 201, 'length' => 1, 'chunkSize' => 1];
            $chunks[] = ['files_id' => $id, 'n' => 0, 'data' => new Binary('x', 0)];
        }
        $collection->getFileCollection()->batchInsert($files);
        $collection->getChunkCollection()->batchInsert($chunks);
        self::assertSame(201, $collection->remove(['batch' => true]));
        self::assertSame(1, $collection->getChunkCollection()->count());
        self::assertSame('x', $collection->createDownload($id)->toString());
        $cursor = $collection->find();
        $cursor->setTypeMap(['root' => 'object']);
        self::assertInstanceOf(stdClass::class, $cursor->toArray()[0]);
    }

    public function testMetadataLockAndCancellation(): void
    {
        $record = new Attachment();
        self::assertNull($record->getFileContent());
        $cancel = static function (ModelEvent $event): void {
            $event->isValid = false;
        };
        $record->on(ActiveRecord::EVENT_BEFORE_INSERT, $cancel);
        self::assertFalse($record->insert(false));
        $record->off(ActiveRecord::EVENT_BEFORE_INSERT);
        $record->setAttribute('version', 1);
        $record->setAttribute('newFileContent', 'keep');
        self::assertTrue($record->insert(false));
        $a = Attachment::findOne($record->getPrimaryKey());
        $b = Attachment::findOne($record->getPrimaryKey());
        self::assertInstanceOf(Attachment::class, $a);
        self::assertInstanceOf(Attachment::class, $b);
        self::assertSame(0, $a->update(false));
        $a->on(ActiveRecord::EVENT_BEFORE_UPDATE, $cancel);
        self::assertFalse($a->update(false));
        $a->off(ActiveRecord::EVENT_BEFORE_UPDATE);
        $a->setAttribute('filename', 'new');
        self::assertSame(1, $a->update(false));
        self::assertSame(2, $a->getAttribute('version'));
        $b->setAttribute('filename', 'stale');
        $this->expectException(StaleObjectException::class);
        $b->update(false);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidFiles(): iterable
    {
        foreach (['writeFile', 'getFileResource', 'getFileContent', 'insert'] as $method) {
            yield "$method missing" => [$method, __DIR__ . '/does-not-exist'];
            yield "$method invalid" => [$method, new stdClass()];
            if ($method === 'writeFile' || $method === 'getFileResource') {
                yield "$method unset" => [$method, null];
            }
        }
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFile(string $method, mixed $file): void
    {
        $record = new Attachment();
        $record->setAttribute('file', $file);
        $this->expectException(InvalidParamException::class);
        $arguments = $method === 'writeFile' ? [$this->ensureTestFilePath() . '/copy'] : [];
        $record->$method(...$arguments);
    }
}

final class Attachment extends ActiveRecord
{
    public function attributes(): array
    {
        return [...parent::attributes(), 'version'];
    }

    public function optimisticLock(): string
    {
        return 'version';
    }
}
