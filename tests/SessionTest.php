<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use yii\console\ErrorHandler;
use yii\mongodb\Exception;
use yii\mongodb\Session;
use yii\helpers\ArrayHelper;
use yiiunit\extensions\mongodb\data\session\DelegatingSessionHandler;

final class SessionTest extends TestCase
{
    /**
     * @var string test session collection name.
     */
    protected static string $sessionCollection = '_test_session';

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection(static::$sessionCollection);
        parent::tearDown();
    }

    /**
     * Creates test session instance.
     * @param array<string, mixed> $config
     */
    protected function createSession(array $config = []): Session
    {
        return new Session(ArrayHelper::merge([
            'db' => $this->getConnection(),
            'sessionCollection' => static::$sessionCollection,
        ], $config));
    }

    // Tests:

    public function testWriteSession(): void
    {
        $session = $this->createSession();

        $id = uniqid('', true);
        $data = [
            'name' => 'value'
        ];
        $dataSerialized = serialize($data);
        $this->assertTrue($session->writeSession($id, $dataSerialized), 'Unable to write session!');

        $collection = $this->getConnection()->getCollection($session->sessionCollection);
        $rows = $this->findAll($collection);
        $this->assertCount(1, $rows, 'No session record!');

        $row = array_shift($rows);
        $this->assertEquals($id, $row['id'], 'Wrong session id!');
        $this->assertEquals($dataSerialized, $row['data'], 'Wrong session data!');
        $this->assertTrue($row['expire'] > time(), 'Wrong session expire!');

        $newData = [
            'name' => 'new value'
        ];
        $newDataSerialized = serialize($newData);
        $this->assertTrue($session->writeSession($id, $newDataSerialized), 'Unable to update session!');

        $rows = $this->findAll($collection);
        $this->assertCount(1, $rows, 'Wrong session records after update!');
        $newRow = array_shift($rows);
        $this->assertEquals($id, $newRow['id'], 'Wrong session id after update!');
        $this->assertEquals($newDataSerialized, $newRow['data'], 'Wrong session data after update!');
        $this->assertTrue($newRow['expire'] >= $row['expire'], 'Wrong session expire after update!');
    }

    #[Depends('testWriteSession')]
    public function testDestroySession(): void
    {
        $session = $this->createSession();

        $id = uniqid('', true);
        $data = [
            'name' => 'value'
        ];
        $dataSerialized = serialize($data);
        $session->writeSession($id, $dataSerialized);

        $this->assertTrue($session->destroySession($id), 'Unable to destroy session!');

        $collection = $this->getConnection()->getCollection($session->sessionCollection);
        $rows = $this->findAll($collection);
        $this->assertEmpty($rows, 'Session record not deleted!');
    }

    #[Depends('testWriteSession')]
    public function testReadSession(): void
    {
        $session = $this->createSession();

        $id = uniqid('', true);
        $data = [
            'name' => 'value'
        ];
        $dataSerialized = serialize($data);
        $session->writeSession($id, $dataSerialized);

        $sessionData = $session->readSession($id);
        $this->assertEquals($dataSerialized, $sessionData, 'Unable to read session!');

        $collection = $this->getConnection()->getCollection($session->sessionCollection);
        [$row] = $this->findAll($collection);
        $newRow = $row;
        $newRow['expire'] = time() - 1;
        unset($newRow['_id']);
        $collection->update(['_id' => $row['_id']], $newRow);

        $sessionData = $session->readSession($id);
        $this->assertEquals('', $sessionData, 'Expired session read!');
    }

    #[Depends('testWriteSession')]
    public function testSessionIdExists(): void
    {
        $session = $this->createSession();

        $id = uniqid('', true);
        $this->assertFalse($session->sessionIdExists($id));
        $session->writeSession($id, 'session data');
        $this->assertTrue($session->sessionIdExists($id));

        $this->getConnection()->getCollection(static::$sessionCollection)->update(['id' => $id], ['expire' => time() - 1]);
        $this->assertFalse($session->sessionIdExists($id), 'Expired session reported as existing!');

        $session->destroySession($id);
        $this->assertFalse($session->sessionIdExists($id));
    }

    public function testGcSession(): void
    {
        $session = $this->createSession();
        $collection = $this->getConnection()->getCollection($session->sessionCollection);
        $collection->batchInsert([
            [
                'id' => uniqid('', true),
                'expire' => time() + 10,
                'data' => 'actual',
            ],
            [
                'id' => uniqid('', true),
                'expire' => time() - 10,
                'data' => 'expired',
            ],
        ]);
        $this->assertTrue($session->gcSession(10), 'Unable to collection garbage session!');

        $rows = $this->findAll($collection);
        $this->assertCount(1, $rows, 'Wrong records count!');
    }

    #[Depends('testWriteSession')]
    public function testWriteCustomField(): void
    {
        $session = $this->createSession();
        $session->writeCallback = static function ($session) {
            return [
                'user_id' => 15
            ];
        };

        $session->writeSession('test', 'session data');

        $rows = $this->findAll($this->getConnection()->getCollection($session->sessionCollection));

        $this->assertEquals('session data', $rows[0]['data']);
        $this->assertEquals(15, $rows[0]['user_id']);
    }

    #[Depends('testWriteSession')]
    #[RunInSeparateProcess]
    public function testStrictMode(): void
    {
        //non-strict-mode test
        $nonStrictSession = $this->createSession([
            'useStrictMode' => false,
        ]);
        $nonStrictSession->close();
        $nonStrictSession->destroySession('non-existing-non-strict');
        $nonStrictSession->setId('non-existing-non-strict');
        $nonStrictSession->open();
        $this->assertEquals('non-existing-non-strict', $nonStrictSession->getId());
        $nonStrictSession->close();

        //strict-mode test
        $strictSession = $this->createSession([
            'useStrictMode' => true,
        ]);
        $strictSession->close();
        $strictSession->destroySession('non-existing-strict');
        $strictSession->setId('non-existing-strict');
        $strictSession->open();
        $id = $strictSession->getId();
        $this->assertNotEquals('non-existing-strict', $id);
        $strictSession->set('strict_mode_test', 'session data');
        $strictSession->close();
        //Ensure session was not stored under forced id
        $strictSession->setId('non-existing-strict');
        $strictSession->open();
        $this->assertNotEquals('session data', $strictSession->get('strict_mode_test'));
        $strictSession->close();
        //Ensure session can be accessed with the new (and thus existing) id.
        $strictSession->setId($id);
        $strictSession->open();
        $this->assertNotEmpty($id);
        $this->assertEquals($id, $strictSession->getId());
        $this->assertEquals('session data', $strictSession->get('strict_mode_test'));
        $strictSession->close();
    }

    /**
     * A configured handler without `validateId()` leaves strict mode to [[Session::openSession()]].
     * PHP 8.6 deprecates such handlers.
     */
    #[RequiresPhp('< 8.6.0-dev')]
    #[RunInSeparateProcess]
    public function testStrictModeWithHandlerWithoutValidateId(): void
    {
        $session = $this->createSession([
            'useStrictMode' => true,
        ]);
        $session->handler = new DelegatingSessionHandler($session);
        $session->close();
        $session->destroySession('non-existing-strict-handler');
        $session->setId('non-existing-strict-handler');
        $session->open();
        $id = $session->getId();
        $this->assertNotEquals('non-existing-strict-handler', $id);
        $session->set('strict_mode_test', 'session data');
        $session->close();
        $this->assertSame('', $session->readSession('non-existing-strict-handler'));
        $session->destroySession($id);
    }

    #[RunInSeparateProcess]
    public function testRegeneratePersistedSession(): void
    {
        $this->mockApplication();
        $session = $this->createSession(['useCookies' => false]);
        $session->regenerateID();
        $session->open();
        try {
            $id = $session->getId();
            $_SESSION['cart'] = 42;
            $data = session_encode();
            self::assertIsString($data);
            $session->writeSession($id, $data);
            $session->regenerateID(false);
            $second = $session->getId();
            self::assertNotSame($id, $second);
            self::assertSame($session->readSession($id), $session->readSession($second));
            $session->regenerateID(true);
            self::assertSame('', $session->readSession($second));
            self::assertStringContainsString('cart', $session->readSession($session->getId()));
        } finally {
            $session->close();
        }
    }

    #[RunInSeparateProcess]
    public function testSessionFieldCallbacks(): void
    {
        $session = $this->createSession([
            'writeCallback' => static fn () => ['data' => 'custom', 'tenant' => 7],
            'readCallback' => static function (array $row): array {
                self::assertSame(7, $row['tenant']);
                return [];
            },
        ]);
        self::assertTrue($session->writeSession('id', 'default'));
        self::assertSame('custom', $session->readSession('id'));
        self::assertSame('', $session->readSession('unknown'));
    }

    #[RunInSeparateProcess]
    public function testRegenerationAfterCloseDoesNotDuplicateSession(): void
    {
        $this->mockApplication();
        $session = $this->createSession(['useCookies' => false]);
        $session->open();
        $id = $session->getId();
        $session->close();
        $session->regenerateID();
        self::assertSame(1, $this->getConnection()->getCollection($session->sessionCollection)->count(['id' => $id]));
    }

    #[RunInSeparateProcess]
    public function testFailedWriteReportsDatabaseError(): void
    {
        $handler = $this->createMock(ErrorHandler::class);
        $handler->expects($this->once())->method('handleException')->with(self::isInstanceOf(Exception::class));
        $this->mockApplication(['components' => ['errorHandler' => $handler]]);
        $this->getConnection()->getDatabase()->createCollection(self::$sessionCollection, ['validator' => ['required' => ['$exists' => true]]]);
        self::assertFalse($this->createSession()->writeSession('id', 'payload'));
    }
}
