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
use Yii;
use yii\helpers\FileHelper;
use yiiunit\extensions\mongodb\data\ar\file\CustomerFileQuery;
use yiiunit\extensions\mongodb\TestCase;
use yiiunit\extensions\mongodb\data\ar\file\ActiveRecord;
use yiiunit\extensions\mongodb\data\ar\file\CustomerFile;

#[Group('file')]
final class ActiveRecordTest extends TestCase
{
    /**
     * @var array<array-key, mixed>[] list of test rows.
     */
    protected array $testRows = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        ActiveRecord::$db = $this->getConnection();
        $this->dropFileCollection(CustomerFile::collectionName());
        $this->setUpTestRows();
        $filePath = $this->getTestFilePath();
        if (!file_exists($filePath)) {
            FileHelper::createDirectory($filePath);
        }
    }

    #[\Override]
    protected function tearDown(): void
    {
        $filePath = $this->getTestFilePath();
        if (file_exists($filePath)) {
            FileHelper::removeDirectory($filePath);
        }
        $this->dropFileCollection(CustomerFile::collectionName());
        parent::tearDown();
    }

    /**
     * @return string test file path.
     */
    #[\Override]
    protected function getTestFilePath(): string
    {
        return Yii::getAlias('@yiiunit/extensions/mongodb/runtime') . DIRECTORY_SEPARATOR . basename(get_class($this)) . '_' . getmypid();
    }

    /**
     * Sets up test rows.
     */
    protected function setUpTestRows(): void
    {
        $collection = $this->getConnection()->getFileCollection(CustomerFile::collectionName());
        $rows = [];
        for ($i = 1; $i <= 10; $i++) {
            $record = [
                'tag' => 'tag' . $i,
                'status' => $i,
            ];
            $content = 'content' . $i;
            $record['_id'] = $collection->insertFileContent($content, $record);
            $record['content'] = $content;
            $rows[] = $record;
        }
        $this->testRows = $rows;
    }

    // Tests :

    public function testFind(): void
    {
        // find one
        $result = CustomerFile::find();
        self::assertSame(CustomerFileQuery::class, $result::class);
        $customer = $result->one();
        self::assertInstanceOf(CustomerFile::class, $customer);

        // find all
        $customers = CustomerFile::find()->all();
        $this->assertCount(10, $customers);
        self::assertInstanceOf(CustomerFile::class, $customers[0]);
        self::assertInstanceOf(CustomerFile::class, $customers[1]);

        // find by _id
        $testId = $this->testRows[0]['_id'];
        $customer = CustomerFile::findOne($testId);
        self::assertInstanceOf(CustomerFile::class, $customer);
        $this->assertEquals($testId, $customer->_id);

        // find by column values
        $customer = CustomerFile::findOne(['tag' => 'tag5']);
        self::assertInstanceOf(CustomerFile::class, $customer);
        $this->assertEquals($this->testRows[4]['_id'], $customer->_id);
        $this->assertEquals('tag5', $customer->tag);
        $customer = CustomerFile::findOne(['tag' => 'unexisting tag']);
        $this->assertNull($customer);

        // find by attributes
        $customer = CustomerFile::find()->where(['status' => 4])->one();
        self::assertInstanceOf(CustomerFile::class, $customer);
        $this->assertEquals(4, $customer->status);

        // find count, sum, average, min, max, distinct
        $this->assertEquals(10, CustomerFile::find()->count());
        $this->assertEquals(1, CustomerFile::find()->where(['status' => 2])->count());
        $this->assertEquals((1 + 10) / 2 * 10, CustomerFile::find()->sum('status'));
        $this->assertEquals((1 + 10) / 2, CustomerFile::find()->average('status'));
        $this->assertEquals(1, CustomerFile::find()->min('status'));
        $this->assertEquals(10, CustomerFile::find()->max('status'));
        $this->assertEquals(range(1, 10), CustomerFile::find()->distinct('status'));

        // scope
        $this->assertEquals(1, CustomerFile::find()->activeOnly()->count());

        // asArray
        $testRow = $this->testRows[2];
        $customer = CustomerFile::find()->where(['_id' => $testRow['_id']])->asArray()->one();
        self::assertIsArray($customer);
        $this->assertEquals($testRow['_id'], $customer['_id']);
        $this->assertEquals($testRow['tag'], $customer['tag']);
        $this->assertEquals($testRow['status'], $customer['status']);

        // indexBy
        $customers = CustomerFile::find()->indexBy('tag')->all();
        self::assertInstanceOf(CustomerFile::class, $customers['tag1']);
        self::assertInstanceOf(CustomerFile::class, $customers['tag2']);

        // indexBy callable
        $customers = CustomerFile::find()->indexBy(function ($customer) {
            return $customer->status . '-' . $customer->status;
        })->all();
        self::assertInstanceOf(CustomerFile::class, $customers['1-1']);
        self::assertInstanceOf(CustomerFile::class, $customers['2-2']);
    }

    public function testInsert(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;

        $this->assertTrue($record->isNewRecord);

        $record->save();

        self::assertInstanceOf(ObjectID::class, $record->_id);
        $this->assertFalse($record->isNewRecord);

        $fileContent = $record->getFileContent();
        $this->assertEmpty($fileContent);
    }

    #[Depends('testInsert')]
    public function testInsertFile(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;

        $fileName = __FILE__;
        $record->setAttribute('file', $fileName);

        $record->save();

        self::assertInstanceOf(ObjectID::class, $record->_id);
        $this->assertFalse($record->isNewRecord);

        $fileContent = $record->getFileContent();
        self::assertIsString($fileContent);
        self::assertStringEqualsFile($fileName, $fileContent);
    }

    #[Depends('testInsert')]
    public function testInsertFileContent(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;

        $newFileContent = 'Test new file content';
        $record->setAttribute('newFileContent', $newFileContent);

        $record->save();

        self::assertInstanceOf(ObjectID::class, $record->_id);
        $this->assertFalse($record->isNewRecord);

        $fileContent = $record->getFileContent();
        $this->assertEquals($newFileContent, $fileContent);
    }

    #[Depends('testInsert')]
    public function testUpdate(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;
        $record->save();

        // save
        $record = CustomerFile::findOne($record->_id);
        self::assertInstanceOf(CustomerFile::class, $record);
        $this->assertEquals(7, $record->status);
        $this->assertFalse($record->isNewRecord);

        $record->status = 9;
        $record->save();
        $this->assertEquals(9, $record->status);
        $this->assertFalse($record->isNewRecord);
        $record2 = CustomerFile::findOne($record->_id);
        self::assertNotNull($record2);
        $this->assertEquals(9, $record2->status);

        // updateAll
        $pk = ['_id' => $record->_id];
        $ret = CustomerFile::updateAll(['status' => 55], $pk);
        $this->assertEquals(1, $ret);
        $record = CustomerFile::findOne($pk);
        self::assertNotNull($record);
        $this->assertEquals(55, $record->status);
    }

    #[Depends('testUpdate')]
    #[Depends('testInsertFileContent')]
    public function testUpdateFile(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;
        $newFileContent = 'Test new file content';
        $record->setAttribute('newFileContent', $newFileContent);
        $record->save();

        $updateFileName = __FILE__;
        $record = CustomerFile::findOne($record->_id);
        self::assertNotNull($record);
        $record->setAttribute('file', $updateFileName);
        $record->status = 55;
        $record->save();
        $fileContent = $record->getFileContent();
        self::assertIsString($fileContent);
        self::assertStringEqualsFile($updateFileName, $fileContent);

        $record2 = CustomerFile::findOne($record->_id);
        self::assertNotNull($record2);
        $this->assertEquals($record->status, $record2->status);
        $fileContent = $record2->getFileContent();
        self::assertIsString($fileContent);
        self::assertStringEqualsFile($updateFileName, $fileContent);
        $this->assertEquals($record->tag, $record2->tag);
    }

    #[Depends('testUpdate')]
    #[Depends('testInsertFileContent')]
    public function testUpdateFileContent(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;
        $newFileContent = 'Test new file content';
        $record->setAttribute('newFileContent', $newFileContent);
        $record->save();

        $updateFileContent = 'New updated file content';
        $record = CustomerFile::findOne($record->_id);
        self::assertNotNull($record);
        $record->setAttribute('newFileContent', $updateFileContent);
        $record->status = 55;
        $record->save();
        $this->assertEquals($updateFileContent, $record->getFileContent());

        $record2 = CustomerFile::findOne($record->_id);
        self::assertNotNull($record2);
        $this->assertEquals($record->status, $record2->status);
        $this->assertEquals($updateFileContent, $record2->getFileContent());
    }

    #[Depends('testInsertFileContent')]
    public function testWriteFile(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;
        $newFileContent = 'Test new file content';
        $record->setAttribute('newFileContent', $newFileContent);
        $record->save();

        $outputFileName = $this->getTestFilePath() . DIRECTORY_SEPARATOR . 'out.txt';
        $this->assertTrue($record->writeFile($outputFileName));
        $this->assertEquals($newFileContent, file_get_contents($outputFileName));

        $record2 = CustomerFile::findOne($record->_id);
        $outputFileName = $this->getTestFilePath() . DIRECTORY_SEPARATOR . 'out_refreshed.txt';
        self::assertNotNull($record2);
        $this->assertTrue($record2->writeFile($outputFileName));
        $this->assertEquals($newFileContent, file_get_contents($outputFileName));
    }

    #[Depends('testInsertFileContent')]
    public function testGetFileResource(): void
    {
        $record = new CustomerFile();
        $record->tag = 'new new';
        $record->status = 7;
        $newFileContent = 'Test new file content';
        $record->setAttribute('newFileContent', $newFileContent);
        $record->save();

        $fileResource = $record->getFileResource();
        self::assertIsResource($fileResource);
        $contents = stream_get_contents($fileResource);
        fclose($fileResource);
        $this->assertEquals($newFileContent, $contents);

        $record2 = CustomerFile::findOne($record->_id);
        self::assertNotNull($record2);
        $fileResource = $record2->getFileResource();
        self::assertIsResource($fileResource);
        $contents = stream_get_contents($fileResource);
        fclose($fileResource);
        $this->assertEquals($newFileContent, $contents);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/pull/146
     */
    #[Depends('testInsert')]
    public function testInsertCustomId(): void
    {
        $record = new CustomerFile();
        $record->_id = 'custom';
        $record->tag = 'new new';
        $record->status = 7;

        $record->save(false);

        $this->assertEquals('custom', $record->_id);
    }
}
