<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use MongoDB\Driver\CursorInterface;
use yii\mongodb\Command;
use yii\mongodb\Connection;
use yii\mongodb\Exception;
use yiiunit\extensions\mongodb\data\ar\ActiveRecord;
use yiiunit\extensions\mongodb\data\ar\Customer;

final class CommandResponseTest extends TestCase
{
    public function testZeroInsertCountIsNotReportedAsSuccess(): void
    {
        $db = $this->getConnection();
        // MongoDB normally throws on a rejected insert. Supply an acknowledged
        // zero-count result from a real write that matched no documents.
        $result = $db->createCommand()->delete('empty_write_result', ['_id' => new \MongoDB\BSON\ObjectId()]);
        self::assertTrue($result->isAcknowledged());
        self::assertSame(0, $result->getInsertedCount());
        $command = $this->getMockBuilder(Command::class)->setConstructorArgs([['db' => $db]])
            ->onlyMethods(['executeBatch'])->getMock();
        $command->expects($this->exactly(2))->method('executeBatch')->willReturn(['result' => $result, 'insertedIds' => []]);
        $connection = $this->getMockBuilder(Connection::class)->setConstructorArgs([['dsn' => $db->dsn]])
            ->onlyMethods(['createCommand'])->getMock();
        $connection->expects($this->exactly(2))->method('createCommand')->willReturn($command);
        $previous = ActiveRecord::$db;
        ActiveRecord::$db = $connection;
        try {
            $customer = new Customer(['name' => 'unsaved']);
            self::assertFalse($customer->insert(false));
            self::assertTrue($customer->getIsNewRecord());
            $this->expectException(Exception::class);
            $this->expectExceptionMessage('Batch insert failed');
            Customer::getCollection()->batchInsert([['name' => 'unsaved']]);
        } finally {
            ActiveRecord::$db = $previous;
        }
    }

    public function testLegacyGroupResponse(): void
    {
        // The group command is no longer available on MongoDB 4.4.
        $cursor = $this->createStub(CursorInterface::class);
        $rows = [['category' => 'books', 'count' => 2]];
        $cursor->method('toArray')->willReturn([['retval' => $rows, 'ok' => 1]]);
        $command = $this->getMockBuilder(Command::class)->setConstructorArgs([['db' => $this->getConnection()]])
            ->onlyMethods(['execute'])->getMock();
        $command->expects($this->once())->method('execute')->willReturn($cursor);
        self::assertSame($rows, $command->group('inventory', ['category'], ['count' => 0], 'function(doc, result) { result.count++; }'));
    }
}
