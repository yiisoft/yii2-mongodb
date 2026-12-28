<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\mongodb\rbac;

/**
 * Role is a special version of [[\yii\rbac\Role]] dedicated to MongoDB RBAC implementation.
 *
 * @author Paul Klimov <klimov.paul@gmail.com>
 * @since 2.0.5
 */
class Role extends \yii\rbac\Role
{
    /**
     * @var array<array-key, mixed>|null list of parent item names.
     */
    public $parents;
}
