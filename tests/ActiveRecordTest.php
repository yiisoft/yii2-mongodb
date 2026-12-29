<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\Depends;
use MongoDB\BSON\Binary;
use MongoDB\BSON\ObjectID;
use MongoDB\BSON\Regex;
use yiiunit\extensions\mongodb\data\ar\ActiveRecord;
use yiiunit\extensions\mongodb\data\ar\Customer;
use yiiunit\extensions\mongodb\data\ar\Animal;
use yiiunit\extensions\mongodb\data\ar\Dog;
use yiiunit\extensions\mongodb\data\ar\Cat;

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
        $this->setUpTestRows();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection(Customer::collectionName());
        parent::tearDown();
    }

    /**
     * Sets up test rows.
     */
    protected function setUpTestRows(): void
    {
        $collection = $this->getConnection()->getCollection('customer');
        $rows = [];
        for ($i = 1; $i <= 10; $i++) {
            $rows[] = [
                'name' => 'name' . $i,
                'email' => 'email' . $i,
                'address' => 'address' . $i,
                'status' => $i,
            ];
        }
        $this->testRows = $collection->batchInsert($rows);
    }

    // Tests :

    public function testFind(): void
    {
        // find one
        $result = Customer::find();
        self::assertSame(\yiiunit\extensions\mongodb\data\ar\CustomerQuery::class, $result::class);
        $customer = $result->one();
        self::assertInstanceOf(Customer::class, $customer);

        // find all
        $customers = Customer::find()->all();
        $this->assertEquals(10, count($customers));
        self::assertInstanceOf(Customer::class, $customers[0]);
        self::assertInstanceOf(Customer::class, $customers[1]);

        // find by _id
        $testId = $this->testRows[0]['_id'];
        $customer = Customer::findOne($testId);
        self::assertInstanceOf(Customer::class, $customer);
        $this->assertEquals($testId, $customer->_id);

        // find by column values
        $customer = Customer::findOne(['name' => 'name5']);
        self::assertInstanceOf(Customer::class, $customer);
        $this->assertEquals($this->testRows[4]['_id'], $customer->_id);
        $this->assertEquals('name5', $customer->name);
        $customer = Customer::findOne(['name' => 'unexisting name']);
        $this->assertNull($customer);

        // find by attributes
        $customer = Customer::find()->where(['status' => 4])->one();
        self::assertInstanceOf(Customer::class, $customer);
        $this->assertEquals(4, $customer->status);

        // find count, sum, average, min, max, distinct
        $this->assertEquals(10, Customer::find()->count());
        $this->assertEquals(1, Customer::find()->where(['status' => 2])->count());
        $this->assertEquals((1 + 10) / 2 * 10, Customer::find()->sum('status'));
        $this->assertEquals((1 + 10) / 2, Customer::find()->average('status'));
        $this->assertEquals(1, Customer::find()->min('status'));
        $this->assertEquals(10, Customer::find()->max('status'));
        $this->assertEquals(range(1, 10), Customer::find()->distinct('status'));

        // scope
        $this->assertEquals(1, Customer::find()->activeOnly()->count());

        // asArray
        $testRow = $this->testRows[2];
        $customer = Customer::find()->where(['_id' => $testRow['_id']])->asArray()->one();
        $this->assertEquals($testRow, $customer);

        // indexBy
        $customers = Customer::find()->indexBy('name')->all();
        self::assertInstanceOf(Customer::class, $customers['name1']);
        self::assertInstanceOf(Customer::class, $customers['name2']);

        // indexBy callable
        $customers = Customer::find()->indexBy(function ($customer) {
            return $customer->status . '-' . $customer->status;
        })->all();
        self::assertInstanceOf(Customer::class, $customers['1-1']);
        self::assertInstanceOf(Customer::class, $customers['2-2']);
    }

    public function testInsert(): void
    {
        $record = new Customer();
        $record->name = 'new name';
        $record->email = 'new email';
        $record->address = 'new address';
        $record->status = 7;

        $this->assertTrue($record->isNewRecord);

        $record->save();

        self::assertInstanceOf(ObjectID::class, $record->_id);
        $this->assertFalse($record->isNewRecord);
    }

    #[Depends('testInsert')]
    public function testUpdate(): void
    {
        $record = new Customer();
        $record->name = 'new name';
        $record->email = 'new email';
        $record->address = 'new address';
        $record->status = 7;
        $record->save();

        // save
        $record = Customer::findOne($record->_id);
        self::assertInstanceOf(Customer::class, $record);
        $this->assertEquals(7, $record->status);
        $this->assertFalse($record->isNewRecord);

        $record->status = 9;
        $record->save();
        $this->assertEquals(9, $record->status);
        $this->assertFalse($record->isNewRecord);
        $record2 = Customer::findOne($record->_id);
        self::assertNotNull($record2);
        $this->assertEquals(9, $record2->status);
        $this->assertEquals('new name', $record2->name);

        // updateAll
        $pk = ['_id' => $record->_id];
        $ret = Customer::updateAll(['status' => 55], $pk);
        $this->assertEquals(1, $ret);
        $record = Customer::findOne($pk);
        self::assertNotNull($record);
        $this->assertEquals(55, $record->status);
    }

    #[Depends('testInsert')]
    public function testDelete(): void
    {
        // delete
        $record = new Customer();
        $record->name = 'new name';
        $record->email = 'new email';
        $record->address = 'new address';
        $record->status = 7;
        $record->save();

        $record = Customer::findOne($record->_id);
        self::assertNotNull($record);
        $record->delete();
        $record = Customer::findOne($record->_id);
        $this->assertNull($record);

        // deleteAll
        $record = new Customer();
        $record->name = 'new name';
        $record->email = 'new email';
        $record->address = 'new address';
        $record->status = 7;
        $record->save();

        $ret = Customer::deleteAll(['name' => 'new name']);
        $this->assertEquals(1, $ret);
        $records = Customer::find()->where(['name' => 'new name'])->all();
        $this->assertEquals(0, count($records));
    }

    public function testUpdateAllCounters(): void
    {
        $this->assertEquals(1, Customer::updateAllCounters(['status' => 10], ['status' => 10]));

        $record = Customer::findOne(['status' => 10]);
        $this->assertNull($record);
    }

    #[Depends('testUpdateAllCounters')]
    public function testUpdateCounters(): void
    {
        $record = Customer::findOne($this->testRows[9]);

        self::assertNotNull($record);
        $originalCounter = $record->status;
        $counterIncrement = 20;
        $record->updateCounters(['status' => $counterIncrement]);
        $this->assertEquals($originalCounter + $counterIncrement, $record->status);

        $refreshedRecord = Customer::findOne($record->_id);
        self::assertNotNull($refreshedRecord);
        $this->assertEquals($originalCounter + $counterIncrement, $refreshedRecord->status);
    }

    #[Depends('testUpdate')]
    public function testUpdateNestedAttribute(): void
    {
        $record = new Customer();
        $record->name = 'new name';
        $record->email = 'new email';
        $record->address = [
            'city' => 'SomeCity',
            'street' => 'SomeStreet',
        ];
        $record->status = 7;
        $record->save();

        // save
        $record = Customer::findOne($record->_id);
        self::assertNotNull($record);
        $newAddress = [
            'city' => 'AnotherCity'
        ];
        $record->address = $newAddress;
        $record->save();
        $record2 = Customer::findOne($record->_id);
        self::assertNotNull($record2);
        $this->assertEquals($newAddress, $record2->address);
    }

    #[Depends('testFind')]
    #[Depends('testInsert')]
    public function testQueryByIntegerField(): void
    {
        $record = new Customer();
        $record->name = 'new name';
        $record->status = 7;
        $record->save();

        $row = Customer::find()->where(['status' => 7])->one();
        $this->assertNotEmpty($row);
        self::assertInstanceOf(Customer::class, $row);
        $this->assertEquals(7, $row->status);

        $rowRefreshed = Customer::find()->where(['status' => $row->status])->one();
        $this->assertNotEmpty($rowRefreshed);
        self::assertInstanceOf(Customer::class, $rowRefreshed);
        $this->assertEquals(7, $rowRefreshed->status);
    }

    public function testExists(): void
    {
        $exists = Customer::find()
            ->where(['name' => 'name1'])
            ->exists();
        $this->assertTrue($exists);

        $exists = Customer::find()
            ->where(['name' => 'not existing name'])
            ->exists();
        $this->assertFalse($exists);
    }

    public function testScalar(): void
    {
        $connection = $this->getConnection();

        $result = Customer::find()
            ->select(['name' => true, '_id' => false])
            ->orderBy(['name' => SORT_ASC])
            ->limit(1)
            ->scalar($connection);
        $this->assertSame('name1', $result);

        $result = Customer::find()
            ->select(['name' => true, '_id' => false])
            ->andWhere(['status' => -1])
            ->scalar($connection);
        $this->assertSame(false, $result);

        $result = Customer::find()
            ->select(['name'])
            ->orderBy(['name' => SORT_ASC])
            ->limit(1)
            ->scalar($connection);
        $this->assertSame('name1', $result);

        $result = Customer::find()
            ->select(['_id'])
            ->limit(1)
            ->scalar($connection);
        self::assertInstanceOf(ObjectID::class, $result);
    }

    public function testColumn(): void
    {
        $connection = $this->getConnection();

        $result = Customer::find()
            ->select(['name' => true, '_id' => false])
            ->orderBy(['name' => SORT_ASC])
            ->limit(2)
            ->column($connection);
        $this->assertEquals(['name1', 'name10'], $result);

        $result = Customer::find()
            ->select(['name' => true, '_id' => false])
            ->andWhere(['status' => -1])
            ->orderBy(['name' => SORT_ASC])
            ->limit(2)
            ->column($connection);
        $this->assertEquals([], $result);

        $result = Customer::find()
            ->select(['name'])
            ->orderBy(['name' => SORT_ASC])
            ->limit(2)
            ->column($connection);
        $this->assertEquals(['name1', 'name10'], $result);

        $result = Customer::find()
            ->select(['_id'])
            ->orderBy(['name' => SORT_ASC])
            ->limit(2)
            ->column($connection);
        self::assertInstanceOf(ObjectID::class, $result[0]);
        self::assertInstanceOf(ObjectID::class, $result[1]);
    }

    public function testModify(): void
    {
        $searchName = 'name7';
        $newName = 'new name';

        $customer = Customer::find()
            ->where(['name' => $searchName])
            ->modify(['$set' => ['name' => $newName]], ['new' => true]);
        self::assertInstanceOf(Customer::class, $customer);
        $this->assertEquals($newName, $customer->name);

        $customer = Customer::find()
            ->where(['name' => 'not existing name'])
            ->modify(['$set' => ['name' => $newName]], ['new' => false]);
        $this->assertNull($customer);
    }

    /**
     * @see https://github.com/yiisoft/yii2/issues/6026
     */
    #[Depends('testInsert')]
    public function testInsertEmptyAttributes(): void
    {
        $record = new Customer();
        $record->save(false);

        self::assertInstanceOf(ObjectID::class, $record->_id);
        $this->assertFalse($record->isNewRecord);
    }

    #[Depends('testFind')]
    #[Depends('testInsert')]
    public function testPopulateRecordCallWhenQueryingOnParentClass(): void
    {
        (new Cat())->save(false);
        (new Dog())->save(false);

        $animal = Animal::find()->where(['type' => Dog::class])->one();
        self::assertInstanceOf(\yiiunit\extensions\mongodb\data\ar\Dog::class, $animal);
        $this->assertEquals('bark', $animal->getDoes());

        $animal = Animal::find()->where(['type' => Cat::class])->one();
        self::assertInstanceOf(\yiiunit\extensions\mongodb\data\ar\Cat::class, $animal);
        $this->assertEquals('meow', $animal->getDoes());
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/79
     */
    public function testToArray(): void
    {
        $record = new Customer();
        $record->name = 'test name';
        $record->email = new Regex('[a-z]@[a-z]', 'i');
        $record->address = new Binary('abcdef', Binary::TYPE_MD5);
        $record->status = 1;
        $record->file_id = new Binary('Test Binary', Binary::TYPE_GENERIC);
        $record->save(false);

        $this->assertEquals($record->attributes, $record->toArray([], [], false));

        $array = $record->toArray([], [], true);
        $this->assertTrue(is_string($array['_id']));
        $this->assertEquals('/[a-z]@[a-z]/i', $array['email']);
        $this->assertEquals('abcdef', $array['address']);
        $this->assertEquals('Test Binary', $array['file_id']);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/pull/146
     */
    #[Depends('testInsert')]
    public function testInsertCustomId(): void
    {
        $record = new Customer();
        $record->_id = 'custom';
        $record->name = 'new name';
        $record->email = 'new email';
        $record->address = 'new address';
        $record->status = 7;

        $record->save(false);

        $this->assertEquals('custom', $record->_id);
    }

    public function testEmulateExecution(): void
    {
        if (!Customer::find()->hasMethod('emulateExecution')) {
            $this->markTestSkipped('"yii2" version 2.0.11 or higher required');
        }

        $this->assertGreaterThan(0, Customer::find()->from('customer')->count());

        $rows = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->all();
        $this->assertSame([], $rows);

        $row = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->one();
        $this->assertSame(null, $row);

        $exists = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->exists();
        $this->assertSame(false, $exists);

        $count = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->count();
        $this->assertSame(0, $count);

        $sum = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->sum('id');
        $this->assertSame(0, $sum);

        $sum = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->average('id');
        $this->assertSame(0, $sum);

        $max = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->max('id');
        $this->assertSame(null, $max);

        $min = Customer::find()
            ->from('customer')
            ->emulateExecution()
            ->min('id');
        $this->assertSame(null, $min);

        $scalar = Customer::find()
            ->select(['id'])
            ->from('customer')
            ->emulateExecution()
            ->scalar();
        $this->assertSame(null, $scalar);

        $column = Customer::find()
            ->select(['id'])
            ->from('customer')
            ->emulateExecution()
            ->column();
        $this->assertSame([], $column);

        $row = Customer::find()
            ->select(['id'])
            ->from('customer')
            ->emulateExecution()
            ->modify(['name' => 'new name']);
        $this->assertSame(null, $row);

        $values = Customer::find()
            ->select(['id'])
            ->from('customer')
            ->emulateExecution()
            ->distinct('name');
        $this->assertSame([], $values);
    }

    public function testMissingAttributeDeclaration(): void
    {
        $record = new class extends \yii\mongodb\ActiveRecord {};
        $this->expectException(\yii\base\InvalidConfigException::class);
        $record->attributes();
    }

    public function testPrimaryKeyOnlyInsert(): void
    {
        $record = new Customer(['_id' => 'external-id', 'name' => 'not persisted']);
        self::assertTrue($record->insert(false, []));
        self::assertSame(['_id' => 'external-id'], Customer::getCollection()->findOne(['_id' => 'external-id']));
    }

    public function testNestedBsonValues(): void
    {
        $record = new Customer();
        $record->address = ['info' => (object) ['city' => 'Paris'], 'limits' => [new \MongoDB\BSON\MinKey()]];
        $data = $record->toArray();
        self::assertSame(['city' => 'Paris'], $data['address']['info']);
        self::assertSame([[]], $data['address']['limits']);
    }
}
