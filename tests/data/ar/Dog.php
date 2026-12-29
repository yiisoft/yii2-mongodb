<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use InvalidArgumentException;

/**
 * Dog
 *
 * @author Jose Lorente <jose.lorente.martin@gmail.com>
 */
class Dog extends Animal
{
    /**
     * {@inheritdoc}
     * @param array<string, mixed> $row
     */
    public static function populateRecord($record, $row): void
    {
        parent::populateRecord($record, $row);

        if (!$record instanceof self) {
            throw new InvalidArgumentException('Unexpected animal type.');
        }
        $record->does = 'bark';
    }
}
