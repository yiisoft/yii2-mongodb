<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\file;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use MongoDB\BSON\ObjectID;
use yii\mongodb\file\Cursor;
use yii\mongodb\file\Download;
use yiiunit\extensions\mongodb\TestCase;

#[Group('file')]
final class CollectionTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropFileCollection('fs');
        parent::tearDown();
    }

    // Tests :

    public function testGetChunkCollection(): void
    {
        $collection = $this->getConnection()->getFileCollection();
        $chunkCollection = $collection->getChunkCollection();
        self::assertSame(\yii\mongodb\Collection::class, $chunkCollection::class);
        self::assertSame(\yii\mongodb\Database::class, $chunkCollection->database::class);
    }

    public function testGetFileCollection(): void
    {
        $collection = $this->getConnection()->getFileCollection();
        $fileCollection = $collection->getFileCollection();
        self::assertSame(\yii\mongodb\Collection::class, $fileCollection::class);
        self::assertSame(\yii\mongodb\Database::class, $fileCollection->database::class);
    }

    public function testEnsureIndexes(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $collection->ensureIndexes();
        $this->assertCount(2, $collection->listIndexes());
        $this->assertCount(2, $collection->getChunkCollection()->listIndexes());

        $collection->dropAllIndexes();
        $collection->ensureIndexes();
        $this->assertCount(1, $collection->listIndexes());

        $collection->ensureIndexes(true);
        $this->assertCount(2, $collection->listIndexes());
    }

    public function testFind(): void
    {
        $collection = $this->getConnection()->getFileCollection();
        $cursor = $collection->find();
        self::assertSame(Cursor::class, $cursor::class);
        self::assertSame($cursor->getInnerIterator()->getServer()->getHost(), $cursor->getServer()->getHost());
        self::assertSame($cursor->getInnerIterator()->isDead(), $cursor->isDead());
        self::assertSame(0, $cursor->count());
    }

    public function testInsertFile(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $filename = __FILE__;
        $id = $collection->insertFile($filename);
        self::assertInstanceOf(ObjectID::class, $id);

        $files = $this->findAll($collection);
        $this->assertEquals(1, count($files));

        $file = $files[0];
        $this->assertEquals(basename($filename), $file['filename']);
        $this->assertEquals(filesize($filename), $file['length']);
    }

    public function testInsertFileContent(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $bytes = 'Test file content';
        $id = $collection->insertFileContent($bytes);
        self::assertInstanceOf(ObjectID::class, $id);

        $files = $this->findAll($collection);
        $this->assertEquals(1, count($files));

        /* @var $file Download */
        $file = $files[0];
        self::assertInstanceOf(Download::class, $file['file']);
        $this->assertEquals($bytes, $file['file']->getBytes());
    }

    #[Depends('testInsertFileContent')]
    public function testGet(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $bytes = 'Test file content';
        $id = $collection->insertFileContent($bytes);

        $file = $collection->get($id);
        self::assertInstanceOf(Download::class, $file);
        $this->assertEquals($bytes, $file->getBytes());
    }

    #[Depends('testGet')]
    public function testDeleteFile(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $bytes = 'Test file content';
        $id = $collection->insertFileContent($bytes);

        $this->assertTrue($collection->delete($id));

        $file = $collection->get($id);
        $this->assertNull($file);
    }

    #[Depends('testInsertFileContent')]
    public function testRemove(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        for ($i = 1; $i <= 10; $i++) {
            $bytes = 'Test file content ' . $i;
            $collection->insertFileContent($bytes, [
                'index' => $i
            ], ['chunkSize' => 15]);
        }

        $this->assertEquals(1, $collection->remove(['index' => ['$in' => [1, 2, 3]]], ['limit' => 1]));
        $this->assertEquals(9, $collection->count());
        $this->assertEquals(18, $collection->getChunkCollection()->count());

        $this->assertEquals(3, $collection->remove(['index' => ['$in' => [5, 7, 9]]]));
        $this->assertEquals(6, $collection->count());
        $this->assertEquals(12, $collection->getChunkCollection()->count());

        $this->assertEquals(6, $collection->remove());
        $this->assertEquals(0, $collection->count());
        $this->assertEquals(0, $collection->getChunkCollection()->count());
    }
}
