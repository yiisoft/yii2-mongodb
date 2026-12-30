<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use MongoDB\BSON\ObjectId;
use yii\base\ModelEvent;
use yii\db\StaleObjectException;
use yii\mongodb\ActiveRecord;
use yii\mongodb\Connection;
use yii\mongodb\Exception;

final class DocumentTransactionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->getConnection();
        $this->mockApplication(['components' => ['mongodb' => $db]]);
        $db->getDatabase()->createCollection('versioned_document');
    }

    protected function tearDown(): void
    {
        if ($this->mongodb?->getInTransaction()) {
            $this->mongodb->rollBackTransaction();
        }
        $this->dropCollection('versioned_document');
        parent::tearDown();
    }

    private function requireReplicaSet(): void
    {
        $info = $this->getConnection()->createCommand(['isMaster' => 1])->execute()->toArray()[0];
        if (!isset($info['setName'])) {
            self::markTestSkipped('Document writes in transactions require a MongoDB replica set.');
        }
    }

    public function testConcurrentWriters(): void
    {
        $first = new VersionedDocument(['title' => 'original', 'version' => 1]);
        self::assertFalse($first->equals(new VersionedDocument()));
        self::assertTrue($first->insert());
        $second = VersionedDocument::findOne($first->getPrimaryKey());
        self::assertInstanceOf(VersionedDocument::class, $second);
        self::assertTrue($first->equals($second));
        self::assertSame(0, $first->update());
        $first->title = 'winner';
        self::assertSame(1, $first->update());
        self::assertSame(2, $first->version);
        $second->title = 'stale';
        try {
            $second->update();
            self::fail('A stale update overwrote a newer version.');
        } catch (StaleObjectException) {
            self::assertSame('winner', VersionedDocument::findOne($first->getPrimaryKey())?->getAttribute('title'));
        }
        $this->expectException(StaleObjectException::class);
        $second->delete();
    }

    public function testValidationAndCancelledWrites(): void
    {
        $record = new VersionedDocument();
        self::assertFalse($record->insert());
        self::assertFalse($record->update());
        $record->title = 'cancelled';
        $cancel = static function (ModelEvent $event): void {
            $event->isValid = false;
        };
        $record->on(ActiveRecord::EVENT_BEFORE_INSERT, $cancel);
        self::assertFalse($record->insert());
        $record->off(ActiveRecord::EVENT_BEFORE_INSERT);
        self::assertTrue($record->insert());
        $record->on(ActiveRecord::EVENT_BEFORE_UPDATE, $cancel);
        $record->on(ActiveRecord::EVENT_BEFORE_DELETE, $cancel);
        self::assertFalse($record->update());
        self::assertFalse($record->delete());
        self::assertSame(1, VersionedDocument::find()->count());
    }

    public function testTransactionalWrites(): void
    {
        $this->requireReplicaSet();
        $record = new VersionedDocument(['title' => 'initial', 'version' => 1, 'atomic' => true]);
        self::assertTrue($record->insert());
        $record->title = 'updated';
        self::assertSame(1, $record->update());
        self::assertSame('updated', VersionedDocument::findOne($record->getPrimaryKey())?->getAttribute('title'));
        self::assertSame(1, $record->delete());
        self::assertFalse(VersionedDocument::find()->exists());
    }

    public function testDocumentLockVisibility(): void
    {
        $this->requireReplicaSet();
        $db = $this->getConnection();
        $id = VersionedDocument::getCollection()->insert(['title' => 'initial']);
        $db->startTransaction();
        $locked = VersionedDocument::LockDocument($id, 'lock');
        self::assertInstanceOf(VersionedDocument::class, $locked);
        self::assertInstanceOf(ObjectId::class, $locked->lock);
        self::assertNull($db->noTransaction(fn () => VersionedDocument::findOne($id)?->getAttribute('lock')));
        $db->rollBackTransaction();
        self::assertNull(VersionedDocument::findOne($id)?->getAttribute('lock'));
        $locked = VersionedDocument::LockDocumentStubbornly($id, 'lock', ['try' => 2]);
        self::assertInstanceOf(VersionedDocument::class, $locked);
        $db->commitTransaction();
        self::assertEquals($locked->lock, VersionedDocument::findOne($id)?->getAttribute('lock'));
    }

    public function testLockConflictStopsAfterRetryLimit(): void
    {
        $this->requireReplicaSet();
        $id = VersionedDocument::getCollection()->insert(['title' => 'initial']);
        $other = new Connection($this->mongoDbConfig);
        $other->startTransaction();
        try {
            VersionedDocument::LockDocument($id, 'lock', [], $other);
            VersionedDocument::LockDocumentStubbornly($id, 'lock', ['try' => 2, 'sleep' => 1000]);
            self::fail('Expected write conflict');
        } catch (Exception $e) {
            self::assertSame(112, $e->getCode());
            self::assertFalse($this->getConnection()->getInTransaction());
        } finally {
            $other->rollBackTransaction();
        }
    }

    public function testRetryingLockRejectsNestedTransactions(): void
    {
        $this->getConnection()->startTransaction();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('in a transaction');
        VersionedDocument::LockDocumentStubbornly(1, 'lock');
    }
}

/**
 * @property string $title
 * @property int $version
 * @property ObjectId|null $lock
 */
final class VersionedDocument extends ActiveRecord
{
    public bool $atomic = false;

    public function attributes(): array
    {
        return ['_id', 'title', 'version', 'lock'];
    }

    public function rules(): array
    {
        return [[['title'], 'required']];
    }

    public function optimisticLock(): string
    {
        return 'version';
    }

    public function transactions(): array
    {
        return $this->atomic ? [self::SCENARIO_DEFAULT => self::OP_ALL] : [];
    }
}
