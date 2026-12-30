<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use MongoDB\BSON\ObjectID;
use yii\db\ActiveQueryInterface;

/**
 * @property ObjectID|string $_id
 * @property int $number
 * @property ObjectID $customer_id
 * @property array<array-key, mixed> $item_ids
 * @property-read Customer $customer
 * @property-read Item[] $items
 */
class CustomerOrder extends ActiveRecord
{
    public static function collectionName(): string
    {
        return 'customer_order';
    }

    public function attributes(): array
    {
        return [
            '_id',
            'number',
            'customer_id',
            'item_ids',
        ];
    }

    public function getCustomer(): ActiveQueryInterface
    {
        return $this->hasOne(Customer::class, ['_id' => 'customer_id']);
    }

    public function getItems(): ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_ids']);
    }
}
