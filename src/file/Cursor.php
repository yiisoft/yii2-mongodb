<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\mongodb\file;

use MongoDB\BSON\Int64;
use MongoDB\Driver\CursorInterface;
use MongoDB\Driver\Server;

/**
 * Cursor is a wrapper around [[\MongoDB\Driver\Cursor]], which allows returning of the
 * record with [[Download]] instance attached.
 *
 * @extends \IteratorIterator<mixed, mixed, CursorInterface>
 *
 * @author Paul Klimov <klimov.paul@gmail.com>
 * @since 2.1
 */
class Cursor extends \IteratorIterator implements \Countable, CursorInterface
{
    /**
     * @var Collection related GridFS collection instance.
     */
    public $collection;


    /**
     * Constructor.
     * @param Collection $collection
     * @param CursorInterface $cursor
     */
    public function __construct(Collection $collection, private readonly CursorInterface $cursor)
    {
        $this->collection = $collection;
        parent::__construct($cursor);
    }

    #[\Override]
    public function getInnerIterator(): CursorInterface
    {
        return $this->cursor;
    }

    /**
     * Return the current element
     * This method is required by the interface [[\Iterator]].
     * @return array<string, mixed>|object|null current row
     */
    #[\Override]
    public function current(): array|object|null
    {
        $value = parent::current();
        if (!is_array($value)) {
            return $value;
        }
        if (!isset($value['file'])) {
            $value['file'] = $this->collection->createDownload(array_intersect_key($value, ['_id' => true, 'filename' => true, 'length' => true, 'chunkSize' => true]));
        }
        return $value;
    }

    /**
     * Counts the documents by consuming this forward-only cursor.
     * This method is required by the interface [[\Countable]].
     * @return int elements count.
     */
    #[\Override]
    public function count(): int
    {
        return iterator_count($this);
    }

    /**
     * Returns an array containing all results for this cursor
     * @return array<array-key, mixed> containing all results for this cursor.
     */
    public function toArray(): array
    {
        $result = [];
        foreach ($this as $key => $value) {
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * Returns the ID for this cursor.
     * @return \MongoDB\BSON\Int64 cursor ID.
     */
    public function getId(): Int64
    {
        return $this->cursor->getId();
    }

    #[\Override]
    public function key(): ?int
    {
        return parent::key();
    }

    #[\Override]
    public function getServer(): Server
    {
        return $this->cursor->getServer();
    }

    #[\Override]
    public function isDead(): bool
    {
        return $this->cursor->isDead();
    }

    /**
     * Sets a type map to use for BSON unserialization.
     * @param array<array-key, mixed> $typemap type map.
     * @return void
     */
    public function setTypeMap(array $typemap): void
    {
        $this->cursor->setTypeMap($typemap);
    }

    /**
     * PHP magic method, which is invoked on attempt of invocation not existing method.
     * It redirects method call to inner iterator.
     * @param string $name method name.
     * @param array<array-key, mixed> $arguments method arguments
     * @return mixed method result.
     */
    public function __call($name, $arguments)
    {
        return $this->cursor->$name(...$arguments);
    }

    /**
     * PHP magic method, which is invoked on attempt of setting not existing property.
     * It passes value to the inner iterator.
     * @param string $name field name.
     * @param mixed $value field value.
     */
    public function __set($name, $value)
    {
        $this->cursor->{$name} = $value;
    }

    /**
     * PHP magic method, which is invoked on attempt of getting not existing property.
     * It returns value from the inner iterator.
     * @param string $name field name.
     * @return mixed field value.
     */
    public function __get($name)
    {
        return $this->cursor->{$name};
    }

    /**
     * PHP magic method, which is invoked on attempt of checking if a property is set.
     * @param string $name field name.
     * @return bool whether field exists or not.
     */
    public function __isset($name)
    {
        $cursor = $this->cursor;
        return isset($cursor->$name);
    }

    /**
     * PHP magic method, which is invoked on attempt of unsetting of property.
     * @param string $name field name.
     */
    public function __unset($name)
    {
        $cursor = $this->cursor;
        unset($cursor->$name);
    }
}
