<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use LogicException;
use MongoDB\BSON\Binary;
use MongoDB\BSON\ObjectID;
use MongoDB\BSON\Regex;
use yii\db\ActiveQueryInterface;
use yii\mongodb\ActiveQuery;
use yiiunit\extensions\mongodb\data\ar\file\CustomerFile;

/**
 * @property ObjectID|string $_id
 * @property-read CustomerOrder[] $orders
 * @property-read CustomerFile|null $file
 * @property string $name
 * @property Regex|string $email
 * @property Binary|string|array<string, mixed> $address
 * @property int $status
 * @property ObjectId|Binary|string $file_id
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
     * @return ActiveQuery
     */
    public function getOrders(): ActiveQuery
    {
        $query = $this->hasMany(CustomerOrder::class, ['customer_id' => '_id']);
        if (!$query instanceof ActiveQuery) {
            throw new LogicException("Expected a MongoDB relation.");
        }
        return $query;
    }

    public function getFile(): ActiveQueryInterface
    {
        return $this->hasOne(CustomerFile::class, ['_id' => 'file_id']);
    }

    /**
     * {@inheritdoc}
     * @return CustomerQuery
     */
    public static function find(): CustomerQuery
    {
        return new CustomerQuery(static::class);
    }
}
