<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\log;

use Error;
use yii\log\Logger;
use yii\mongodb\log\MongoDbTarget;
use yiiunit\extensions\mongodb\TestCase;

final class MongoDbTargetTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection('log');
        parent::tearDown();
    }

    /**
     * @return MongoDbTarget test log target
     */
    protected function createLogTarget(): MongoDbTarget
    {
        return new MongoDbTarget([
            'db' => $this->getConnection(),
        ]);
    }

    // Tests :

    public function testExport(): void
    {
        $target = $this->createLogTarget();

        $target->messages = [
            [
                'test',
                Logger::LEVEL_WARNING,
                'test',
                time() - 1,
            ],
            [
                'info',
                Logger::LEVEL_INFO,
                'test',
                time(),
            ]
        ];

        $target->export();

        $rows = $this->findAll($this->getConnection()->getCollection($target->logCollection));
        $this->assertCount(2, $rows);

        $this->assertEquals($target->messages[0][0], $rows[0]['message']);
        $this->assertEquals($target->messages[0][1], $rows[0]['level']);
        $this->assertEquals($target->messages[0][2], $rows[0]['category']);
        $this->assertEquals($target->messages[0][3], $rows[0]['log_time']);

        $this->assertEquals($target->messages[1][0], $rows[1]['message']);
        $this->assertEquals($target->messages[1][1], $rows[1]['level']);
        $this->assertEquals($target->messages[1][2], $rows[1]['category']);
        $this->assertEquals($target->messages[1][3], $rows[1]['log_time']);
    }

    public function testStructuredAndThrowableMessages(): void
    {
        $target = $this->createLogTarget();
        $target->messages = [
            [new Error('broken'), Logger::LEVEL_ERROR, 'error', time()],
            [['item' => 42], Logger::LEVEL_INFO, 'context', time()],
        ];
        $target->export();
        $rows = $this->findAll($this->getConnection()->getCollection($target->logCollection));
        $messages = array_column($rows, 'message', 'category');
        self::assertStringContainsString('Error: broken', $messages['error']);
        self::assertStringContainsString("'item' => 42", $messages['context']);
    }
}
