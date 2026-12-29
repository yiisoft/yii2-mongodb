<?php

declare(strict_types = 1);

use yii\BaseYii;
use yii\mongodb\Connection;

class Yii extends BaseYii
{
    /**
     * @var BaseApplication
     */
    public static $app;
}

/**
 * @property-read Connection $mongodb
 */
abstract class BaseApplication extends yii\base\Application
{
}
