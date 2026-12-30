<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use Yii;
use yii\base\InvalidConfigException;
use yii\console\Controller;
use yii\debug\controllers\DefaultController;
use yii\debug\LogTarget;
use yii\debug\Module;
use yii\mongodb\debug\ExplainAction;
use yii\mongodb\debug\MongoDbPanel;
use yii\web\Application;
use yii\web\HttpException;

final class DebugPanelTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->dropCollection('profile_items');
        parent::tearDown();
    }

    public function testRequiresDebugController(): void
    {
        $this->mockApplication();
        $controller = new Controller('other', Yii::$app);
        $action = new ExplainAction('explain', $controller);
        $this->expectException(InvalidConfigException::class);
        $action->run(0, 'unknown');
    }

    public function testExplainLoggedQuery(): void
    {
        $db = $this->getConnection();
        $path = $this->ensureTestFilePath();
        $this->mockApplication(['components' => [
            'mongodb' => $db,
            'request' => ['scriptFile' => __FILE__, 'scriptUrl' => '/index.php', 'url' => '/index.php', 'cookieValidationKey' => 'test'],
            'assetManager' => ['basePath' => $path, 'baseUrl' => '/assets', 'bundles' => false],
        ]], Application::class);
        $module = new Module('debug', Yii::$app, ['dataPath' => $path]);
        $target = new LogTarget($module);
        $module->logTarget = $target;
        $panel = new MongoDbPanel(['module' => $module, 'id' => 'mongodb']);
        $module->panels = ['mongodb' => $panel];
        $controller = new DefaultController('default', $module);
        Yii::$app->controller = $controller;
        $items = $db->getCollection('profile_items');
        $id = $items->insert(['status' => 1]);
        $logger = Yii::getLogger();
        $interval = $logger->flushInterval;
        $logger->flushInterval = 0;
        $offset = count($logger->messages);
        $level = $logger->traceLevel;
        try {
            $logger->traceLevel = 3;
            $items->find(['_id' => ['$in' => [$id]], 'status' => 1], ['status'], ['sort' => ['status' => SORT_ASC]])->toArray();
            $items->count();
            Yii::beginProfile('find({"filter":{}})', 'yii\mongodb\Command::query');
            Yii::endProfile('find({"filter":{}})', 'yii\mongodb\Command::query');
        } finally {
            $logger->traceLevel = $level;
            $logger->flushInterval = $interval;
        }
        $target->messages = array_slice($logger->messages, $offset);
        $messages = $panel->getProfileLogs();
        self::assertNotEmpty($messages);
        $tag = $target->tag;
        file_put_contents("$path/index.data", serialize([$tag => ['tag' => $tag]]));
        file_put_contents("$path/$tag.data", serialize([
            'summary' => ['tag' => $tag], 'exceptions' => [], 'mongodb' => serialize(['messages' => $messages]),
        ]));
        $action = new ExplainAction('mongodb-explain', $controller, ['panel' => $panel]);
        $explained = false;
        foreach ($panel->calculateTimings() as $seq => $timing) {
            $result = $action->run($seq, $tag);
            if (str_starts_with($timing['info'], 'find(') && str_contains($timing['info'], 'profile_items')) {
                $plan = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
                self::assertSame(1, $plan['executionStats']['nReturned']);
                $explained = true;
            } else {
                self::assertSame('', $result);
            }
        }
        self::assertTrue($explained);
        self::assertSame('MongoDB', $panel->getSummaryName());
        $html = $panel->getDetail();
        self::assertStringContainsString('profile_items', $html);
        self::assertStringContainsString('mongodb-explain', $html);
        $this->expectException(HttpException::class);
        $action->run(9999, $tag);
    }
}
