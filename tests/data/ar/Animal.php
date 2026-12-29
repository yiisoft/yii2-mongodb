<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\ar;

use MongoDB\BSON\ObjectID;
use UnexpectedValueException;

/**
 * Animal
 *
 * @property ObjectID|string $_id
 * @property string $type
 *
 * @author Jose Lorente <jose.lorente.martin@gmail.com>
 */
class Animal extends ActiveRecord
{
    public ?string $does = null;

    public static function collectionName(): string
    {
        return 'test_animals';
    }

    public function attributes(): array
    {
        return ['_id', 'type'];
    }

    public function init(): void
    {
        parent::init();
        $this->type = static::class;
    }

    public function getDoes(): ?string
    {
        return $this->does;
    }

    /**
     * @param array<array-key, mixed> $row
     * @return Animal
     */
    public static function instantiate($row): self
    {
        $class = $row['type'];
        if (!is_a($class, self::class, true)) {
            throw new UnexpectedValueException('Invalid animal type.');
        }
        return new $class();
    }
}
