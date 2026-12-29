<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar\file;

/**
 * @property \MongoDB\BSON\ObjectId|string $_id
 * @property string $tag
 * @property int $status
 * @property string $filename
 * @property int $length
 * @property int $chunkSize
 * @property \MongoDB\BSON\UTCDateTime $uploadDate
 * @property string $md5
 */
class CustomerFile extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function collectionName(): string
    {
        return 'customer_fs';
    }

    /**
     * {@inheritdoc}
     */
    public function attributes(): array
    {
        return array_merge(
            parent::attributes(),
            [
                'tag',
                'status',
            ]
        );
    }

    /**
     * {@inheritdoc}
     * @return CustomerFileQuery
     */
    public static function find(): CustomerFileQuery
    {
        return new CustomerFileQuery(get_called_class());
    }
}
