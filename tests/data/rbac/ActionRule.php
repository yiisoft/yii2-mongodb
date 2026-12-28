<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\rbac;

use yii\rbac\Rule;

class ActionRule extends Rule
{
    public $name = 'action_rule';
    public string $action = 'read';


    /**
     * {@inheritdoc}
     * @param array<string, mixed> $params
     */
    public function execute($user, $item, $params): bool
    {
        return $this->action === 'all' || $this->action === $params['action'];
    }
}
