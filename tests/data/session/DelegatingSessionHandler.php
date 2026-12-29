<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\data\session;

use SessionHandlerInterface;
use yii\web\Session;

/**
 * Session handler that forwards the storage callbacks to the session component, like a logging decorator does.
 * It does not implement `validateId()`, so PHP does not validate session IDs through it in strict mode.
 */
final readonly class DelegatingSessionHandler implements SessionHandlerInterface
{
    public function __construct(private Session $session)
    {
    }

    #[\Override]
    public function open(string $path, string $name): bool
    {
        return $this->session->openSession($path, $name);
    }

    #[\Override]
    public function close(): bool
    {
        return $this->session->closeSession();
    }

    #[\Override]
    public function read(string $id): string|false
    {
        return $this->session->readSession($id);
    }

    #[\Override]
    public function write(string $id, string $data): bool
    {
        return $this->session->writeSession($id, $data);
    }

    #[\Override]
    public function destroy(string $id): bool
    {
        return $this->session->destroySession($id);
    }

    #[\Override]
    public function gc(int $maxLifetime): int|false
    {
        return $this->session->gcSession($maxLifetime) ? 0 : false;
    }
}
