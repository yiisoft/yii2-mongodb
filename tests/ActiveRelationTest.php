<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\Depends;
use yiiunit\extensions\mongodb\data\ar\ActiveRecord;
use yiiunit\extensions\mongodb\data\ar\Customer;
use yiiunit\extensions\mongodb\data\ar\CustomerOrder;
use yiiunit\extensions\mongodb\data\ar\Item;

final class ActiveRelationTest extends TestCase
{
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
        $this->dropCollection(CustomerOrder::collectionName());
        $this->dropCollection(Item::collectionName());
        parent::tearDown();
    }

    /**
     * Sets up test rows.
     */
    protected function setUpTestRows(): void
    {
        $customers = [];
        for ($i = 1; $i <= 5; $i++) {
            $customers[] = [
                'name' => 'name' . $i,
                'email' => 'email' . $i,
                'address' => 'address' . $i,
                'status' => $i,
            ];
        }
        $customerCollection = $this->getConnection()->getCollection('customer');
        $customers = $customerCollection->batchInsert($customers);

        $items = [];
        for ($i = 1; $i <= 10; $i++) {
            $items[] = [
                'name' => 'name' . $i,
                'price' => $i,
            ];
        }
        $itemCollection = $this->getConnection()->getCollection('item');
        $items = $itemCollection->batchInsert($items);

        $customerOrders = [];
        foreach ($customers as $i => $customer) {
            $customerOrders[] = [
                'customer_id' => $customer['_id'],
                'number' => $customer['status'],
                'item_ids' => [
                    $items[$i]['_id'],
                    $items[$i + 5]['_id'],
                ],
            ];
            $customerOrders[] = [
                'customer_id' => $customer['_id'],
                'number' => $customer['status'] + 100,
                'item_ids' => [
                    $items[$i]['_id'],
                    $items[$i + 5]['_id'],
                ],
            ];
        }
        $customerOrderCollection = $this->getConnection()->getCollection('customer_order');
        $customerOrderCollection->batchInsert($customerOrders);
    }

    // Tests :

    public function testFindLazy(): void
    {
        $order = CustomerOrder::findOne(['number' => 2]);
        self::assertNotNull($order);
        $this->assertFalse($order->isRelationPopulated('customer'));
        $customer = $order->customer;
        $this->assertTrue($order->isRelationPopulated('customer'));
        $this->assertEquals((string) $customer->_id, (string) $order->customer_id);
        $this->assertEquals(1, count($order->relatedRecords));

        $customer = Customer::findOne(['status' => 2]);
        self::assertNotNull($customer);
        $this->assertFalse($customer->isRelationPopulated('orders'));
        $orders = $customer->orders;
        $this->assertTrue($customer->isRelationPopulated('orders'));
        self::assertCount(2, $orders);
        $this->assertEquals((string) $customer->_id, (string) $orders[0]->customer_id);
    }

    public function testFindEager(): void
    {
        $orders = CustomerOrder::find()->with('customer')->all();
        $this->assertCount(10, $orders);
        self::assertInstanceOf(CustomerOrder::class, $orders[0]);
        self::assertInstanceOf(CustomerOrder::class, $orders[1]);
        $this->assertTrue($orders[0]->isRelationPopulated('customer'));
        $this->assertTrue($orders[1]->isRelationPopulated('customer'));
        self::assertSame(Customer::class, $orders[0]->customer::class);
        $this->assertEquals((string) $orders[0]->customer->_id, (string) $orders[0]->customer_id);
        self::assertSame(Customer::class, $orders[1]->customer::class);
        $this->assertEquals((string) $orders[1]->customer->_id, (string) $orders[1]->customer_id);

        $customers = Customer::find()->with('orders')->all();
        $this->assertCount(5, $customers);
        self::assertInstanceOf(Customer::class, $customers[0]);
        self::assertInstanceOf(Customer::class, $customers[1]);
        $this->assertTrue($customers[0]->isRelationPopulated('orders'));
        $this->assertTrue($customers[1]->isRelationPopulated('orders'));
        $this->assertNotEmpty($customers[0]->orders);
        self::assertSame(CustomerOrder::class, $customers[0]->orders[0]::class);
        $this->assertEquals((string) $customers[0]->_id, (string) $customers[0]->orders[0]->customer_id);
    }

    /**
     * @see https://github.com/yiisoft/yii2/issues/5411
     */
    #[Depends('testFindEager')]
    public function testFindEagerHasManyByArrayKey(): void
    {
        $order = CustomerOrder::find()->where(['number' => 1])->with('items')->one();
        self::assertInstanceOf(CustomerOrder::class, $order);
        $this->assertNotEmpty($order->items);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/173
     */
    public function testApplyLink(): void
    {
        $customer = Customer::find()->orderBy(['_id' => SORT_DESC])->limit(1)->one();

        self::assertInstanceOf(Customer::class, $customer);
        $this->assertCount(2, $customer->getOrders()->all());
        $this->assertEquals(2, $customer->getOrders()->count());
        $this->assertEquals(110, $customer->getOrders()->sum('number'));
        $this->assertEquals(55, $customer->getOrders()->average('number'));
        $this->assertEquals([5, 105], $customer->getOrders()->distinct('number'));
        $order = $customer->getOrders()->modify(['$set' => ['number' => 5]]);
        self::assertInstanceOf(CustomerOrder::class, $order);
        self::assertSame((string) $customer->_id, (string) $order->customer_id);
    }
}
