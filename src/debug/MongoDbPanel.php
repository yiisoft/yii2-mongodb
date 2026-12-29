<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\mongodb\debug;

use Yii;
use yii\debug\models\search\Db;
use yii\debug\panels\DbPanel;
use yii\log\Logger;

/**
 * MongoDbPanel panel that collects and displays MongoDB queries performed.
 *
 * @property-read array<array-key, mixed> $profileLogs
 *
 * @author Klimov Paul <klimov@zfort.com>
 * @since 2.0.1
 */
class MongoDbPanel extends DbPanel
{
    /**
     * {@inheritdoc}
     */
    public $db = 'mongodb';


    /**
     * {@inheritdoc}
     * @return void
     */
    public function init()
    {
        $this->actions['mongodb-explain'] = [
            'class' => 'yii\\mongodb\\debug\\ExplainAction',
            'panel' => $this,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getName()
    {
        return 'MongoDB';
    }

    /**
     * {@inheritdoc}
     */
    public function getSummaryName()
    {
        return 'MongoDB';
    }

    /**
     * {@inheritdoc}
     */
    public function getDetail()
    {
        $searchModel = new Db();

        $request = Yii::$app->request;
        if (!$request instanceof \yii\web\Request || !$searchModel->load($request->getQueryParams())) {
            $searchModel->load($this->defaultFilter, '');
        }

        $dataProvider = $searchModel->search($this->getModels());
        $sort = $dataProvider->getSort();
        if ($sort instanceof \yii\data\Sort) {
            $sort->defaultOrder = $this->defaultOrder;
        }

        return Yii::$app->view->render('@yii/mongodb/debug/views/detail', [
            'panel' => $this,
            'hasExplain' => $this->hasExplain(),
            'dataProvider' => $dataProvider,
            'searchModel' => $searchModel,
        ]);
    }

    /**
     * Returns all profile logs of the current request for this panel.
     * @return array<array-key, mixed>
     */
    public function getProfileLogs()
    {
        /** @var \yii\debug\LogTarget $target Initialized by the debug module. */
        $target = $this->module->logTarget;

        return $target->filterMessages($target->messages, Logger::LEVEL_PROFILE, [
            'yii\mongodb\Command::*',
            'yii\mongodb\Query::*',
            'yii\mongodb\BatchQueryResult::*',
        ]);
    }

    /**
     * {@inheritdoc}
     */
    protected function hasExplain()
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function getQueryType($timing)
    {
        $timing = ltrim($timing);
        $timing = explode('(', $timing, 2)[0];
        $matches = explode('.', $timing);

        return array_pop($matches);
    }

    /**
     * {@inheritdoc}
     */
    public static function canBeExplained($type)
    {
        return $type === 'find';
    }
}
