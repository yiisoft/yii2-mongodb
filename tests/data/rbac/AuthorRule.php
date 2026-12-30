<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\rbac;

use yii\rbac\Rule;

/**
 * Checks if authorID matches userID passed via params
 */
class AuthorRule extends Rule
{
    public $name = 'isAuthor';
    public bool $reallyReally = false;

    /**
     * {@inheritdoc}
     * @param array<string, mixed> $params
     */
    public function execute($user, $item, $params): bool
    {
        return $params['authorID'] === $user;
    }
}
