<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use LogicException;
use yii\mongodb\Connection;

/**
 * Test Mongo ActiveRecord
 */
class ActiveRecord extends \yii\mongodb\ActiveRecord
{
    public static ?Connection $db = null;


    /**
     * {@inheritdoc}
     */
    public static function getDb(): Connection
    {
        return self::$db ?? throw new LogicException('Test database is not configured.');
    }
}
