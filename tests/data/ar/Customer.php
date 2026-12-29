<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use yiiunit\extensions\mongodb\data\ar\file\CustomerFile;

/**
 * @property \MongoDB\BSON\ObjectID|string $_id
 * @property-read CustomerOrder[] $orders
 * @property-read CustomerFile|null $file
 * @property string $name
 * @property \MongoDB\BSON\Regex|string $email
 * @property \MongoDB\BSON\Binary|string|array<string, mixed> $address
 * @property int $status
 * @property \MongoDB\BSON\ObjectId|\MongoDB\BSON\Binary|string $file_id
 */
class Customer extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function collectionName(): string
    {
        return 'customer';
    }

    /**
     * {@inheritdoc}
     */
    public function attributes(): array
    {
        return [
            '_id',
            'name',
            'email',
            'address',
            'status',
            'file_id',
        ];
    }

    /**
     * @return \yii\mongodb\ActiveQuery
     */
    public function getOrders(): \yii\mongodb\ActiveQuery
    {
        $query = $this->hasMany(CustomerOrder::class, ['customer_id' => '_id']);
        if (!$query instanceof \yii\mongodb\ActiveQuery) {
            throw new \LogicException("Expected a MongoDB relation.");
        }
        return $query;
    }

    public function getFile(): \yii\db\ActiveQueryInterface
    {
        return $this->hasOne(CustomerFile::class, ['_id' => 'file_id']);
    }

    /**
     * {@inheritdoc}
     * @return CustomerQuery
     */
    public static function find(): CustomerQuery
    {
        return new CustomerQuery(get_called_class());
    }
}
