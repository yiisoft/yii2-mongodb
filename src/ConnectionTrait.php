<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\mongodb;

use yii\di\Instance;

/**
 * Resolves the configurable db component to a MongoDB connection.
 * @internal
 */
trait ConnectionTrait
{
    private function mongoConnection(): Connection
    {
        return $this->db instanceof Connection ? $this->db : Instance::ensure($this->db, Connection::class);
    }
}
