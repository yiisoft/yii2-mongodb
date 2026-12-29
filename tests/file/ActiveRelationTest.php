<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\file;

use PHPUnit\Framework\Attributes\Group;
use yiiunit\extensions\mongodb\data\ar\Customer;
use yiiunit\extensions\mongodb\data\ar\file\CustomerFile;
use yiiunit\extensions\mongodb\TestCase;

#[Group('file')]
final class ActiveRelationTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        \yiiunit\extensions\mongodb\data\ar\ActiveRecord::$db = $this->getConnection();
        \yiiunit\extensions\mongodb\data\ar\file\ActiveRecord::$db = $this->getConnection();
        $this->setUpTestRows();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection(Customer::collectionName());
        $this->dropCollection(CustomerFile::collectionName());
        parent::tearDown();
    }

    /**
     * Sets up test rows.
     */
    protected function setUpTestRows(): void
    {
        $fileCollection = $this->getConnection()->getFileCollection(CustomerFile::collectionName());
        $customers = [];
        $files = [];
        for ($i = 1; $i <= 5; $i++) {
            $file = [
                'tag' => 'tag' . $i,
                'status' => $i,
            ];
            $content = 'content' . $i;
            $file['_id'] = $fileCollection->insertFileContent($content, $file);
            $file['content'] = $content;
            $files[] = $file;

            $customers[] = [
                'name' => 'name' . $i,
                'email' => 'email' . $i,
                'address' => 'address' . $i,
                'status' => $i,
                'file_id' => $file['_id'],
            ];
        }
        $customerCollection = $this->getConnection()->getCollection(Customer::collectionName());
        $customers = $customerCollection->batchInsert($customers);
    }

    // Tests :

    public function testFindLazy(): void
    {
        $customer = Customer::findOne(['status' => 2]);
        self::assertNotNull($customer);
        $this->assertFalse($customer->isRelationPopulated('file'));
        $file = $customer->file;
        $this->assertTrue($customer->isRelationPopulated('file'));
        self::assertInstanceOf(CustomerFile::class, $file);
        $this->assertEquals((string) $file->_id, (string) $customer->file_id);
        $this->assertEquals(1, count($customer->relatedRecords));
    }

    public function testFindEager(): void
    {
        $customers = Customer::find()->with('file')->all();
        $this->assertEquals(5, count($customers));
        self::assertInstanceOf(Customer::class, $customers[0]);
        self::assertInstanceOf(Customer::class, $customers[1]);
        $this->assertTrue($customers[0]->isRelationPopulated('file'));
        $this->assertTrue($customers[1]->isRelationPopulated('file'));
        self::assertInstanceOf(CustomerFile::class, $customers[0]->file);
        $this->assertEquals((string) $customers[0]->file->_id, (string) $customers[0]->file_id);
        self::assertInstanceOf(CustomerFile::class, $customers[1]->file);
        $this->assertEquals((string) $customers[1]->file->_id, (string) $customers[1]->file_id);
    }
}
