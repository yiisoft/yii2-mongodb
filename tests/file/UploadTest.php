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
use yiiunit\extensions\mongodb\TestCase;

#[Group('file')]
final class UploadTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropFileCollection('fs');
        parent::tearDown();
    }

    // Tests :

    public function testAddContent(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $upload = $collection->createUpload();
        $document = $upload->addContent('content line 1')
            ->addContent('content line 2')
            ->complete();

        self::assertInstanceOf(ObjectID::class, $document['_id']);
        $this->assertEquals(1, $collection->count());
        $this->assertEquals(1, $collection->getChunkCollection()->count());
    }

    #[Depends('testAddContent')]
    public function testAddContentChunk(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $upload = $collection->createUpload();
        $upload->chunkSize = 10;
        $document = $upload->addContent('0123456789-tail')->complete();

        self::assertInstanceOf(ObjectID::class, $document['_id']);
        $this->assertEquals(1, $collection->count());
        $this->assertEquals(2, $collection->getChunkCollection()->count());
    }

    public function testAddStream(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $upload = $collection->createUpload();

        $resource = fopen(__FILE__, 'rb');

        self::assertIsResource($resource);
        $document = $upload->addStream($resource)->complete();

        self::assertInstanceOf(ObjectID::class, $document['_id']);
        $this->assertEquals(1, $collection->count());
        $this->assertEquals(1, $collection->getChunkCollection()->count());
    }

    #[Depends('testAddContent')]
    public function testCancel(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $upload = $collection->createUpload();
        $document = $upload->addContent('content line 1');
        $document->cancel();

        $this->assertEquals(0, $collection->count());
        $this->assertEquals(0, $collection->getChunkCollection()->count());
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/179
     */
    #[Depends('testAddContent')]
    public function testCustomId(): void
    {
        $collection = $this->getConnection()->getFileCollection();

        $id = new ObjectID();
        $upload = $collection->createUpload([
            'document' => [
                '_id' => $id,
            ]
        ]);
        $document = $upload->addContent('object ID')->complete();
        $this->assertSame($id, $document['_id']);

        $id = '5889da846748383ce0556bd9';
        $upload = $collection->createUpload([
            'document' => [
                '_id' => $id,
            ]
        ]);
        $document = $upload->addContent('object ID')->complete();
        $this->assertSame($id, (string)$document['_id']);

        $id = 'custom-id';
        $upload = $collection->createUpload([
            'document' => [
                '_id' => $id,
            ]
        ]);
        $document = $upload->addContent('object ID')->complete();
        $this->assertSame($id, $document['_id']);
    }
}
