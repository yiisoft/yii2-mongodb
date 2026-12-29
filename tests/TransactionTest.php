<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use yii\mongodb\Connection;
use yii\mongodb\Exception;
use yii\mongodb\Transaction;

final class TransactionTest extends TestCase
{
    public function testSessionScope(): void
    {
        $db = $this->getConnection(false, false);
        $ended = 0;
        $db->on(Connection::EVENT_END_SESSION, static function () use (&$ended): void {
            ++$ended;
        });
        $session = $db->startSessionOnce(['defaultTransactionOptions' => [
            'readConcern' => 'snapshot',
            'writeConcern' => 'majority',
            'readPreference' => 'primary',
        ]]);
        self::assertSame($session, $db->startSessionOnce());
        self::assertNotEmpty($session->getId());
        self::assertTrue($db->getInSession());
        self::assertFalse($db->getInTransaction());
        self::assertSame(1.0, $db->createCommand(['ping' => 1])->execute()->toArray()[0]['ok']);
        $next = $db->startSession(['defaultTransactionOptions' => [
            'writeConcern' => [1, 1000],
            'readPreference' => ['primary'],
        ]]);
        self::assertNotSame($session, $next);
        self::assertSame(1, $ended);
        self::assertFalse($db->noTransaction(fn () => $db->getInSession()));
        self::assertSame($next, $db->getSession());
    }

    public function testExplicitTransaction(): void
    {
        $db = $this->getConnection();
        $session = $db->startTransactionOnce(['writeConcern' => [1], 'readPreference' => ['primary']]);
        self::assertSame($session, $db->startTransactionOnce());
        $transaction = $session->getTransaction();
        self::assertSame(Transaction::STATE_STARTING, $transaction->getState());
        self::assertTrue($transaction->getIsActive());
        $db->commitTransaction();
        self::assertSame(Transaction::STATE_COMMITTED, $transaction->getState());
        $db->startTransaction();
        $db->rollBackTransaction();
        self::assertFalse($db->getInTransaction());
    }

    public function testNestedStartFails(): void
    {
        $session = $this->getConnection()->startTransaction();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Nested transaction');
        try {
            $session->getTransaction()->start();
        } finally {
            $session->getTransaction()->rollBack();
        }
    }

    public function testCommitWithoutSessionFails(): void
    {
        $this->expectException(Exception::class);
        $this->getConnection()->commitTransaction();
    }

    public function testRollbackWithoutTransactionFails(): void
    {
        $db = $this->getConnection();
        $db->startSession();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('transaction not started');
        $db->rollBackTransaction();
    }

    public function testCallbackOutcome(): void
    {
        $db = $this->getConnection();
        $db->transactionOnce(function () use ($db): void {
            $session = $db->getSession();
            $db->transactionOnce(function () use ($db, $session): void {
                self::assertSame($session, $db->getSession());
                self::assertTrue($db->getInTransaction());
            });
        }, ['readConcern' => 'snapshot', 'readPreference' => 'primary', 'writeConcern' => 'majority']);
        self::assertSame(Transaction::STATE_COMMITTED, $db->getSession()?->getTransaction()->getState());
        $db->transaction(static fn () => false);
        self::assertSame(Transaction::STATE_ABORTED, $db->getSession()?->getTransaction()->getState());
        try {
            $db->transaction(static fn () => throw new \RuntimeException('cancel'));
            self::fail('Exception swallowed');
        } catch (\RuntimeException $e) {
            self::assertSame('cancel', $e->getMessage());
        }
        self::assertSame(Transaction::STATE_ABORTED, $db->getSession()?->getTransaction()->getState());
    }
}
