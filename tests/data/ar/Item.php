<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use MongoDB\BSON\ObjectID;

/**
 * @property ObjectID|string $_id
 * @property string $name
 * @property float $price
 */
class Item extends ActiveRecord
{
    public static function collectionName(): string
    {
        return 'item';
    }

    public function attributes(): array
    {
        return [
            '_id',
            'name',
            'price',
        ];
    }
}
