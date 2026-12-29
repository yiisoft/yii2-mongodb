<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\DataProvider;
use MongoDB\BSON\Javascript;
use MongoDB\BSON\ObjectID;

final class LogBuilderTest extends TestCase
{
    /**
     * Data provider for [[testEncodeData]].
     * @return list<array{string|ObjectID|Javascript, string}> test data
     */
    public static function dataProviderEncodeData(): array
    {
        return [
            [
                'foo',
                '"foo"',
            ],
            [
                new ObjectID('57684eed962078354a21ec11'),
                '"MongoDB\\\\BSON\\\\ObjectID(57684eed962078354a21ec11)"',
            ],
            [
                new Javascript('function () { return "[scope] => "; }', ['secret' => 'private']),
                json_encode(Javascript::class . '(function () { return "[scope] => "; })', JSON_THROW_ON_ERROR),
            ],
            [
                new Javascript('function () {return 0;}'),
                '"MongoDB\\\\BSON\\\\Javascript(function () {return 0;})"'
            ],
        ];
    }

    /**
     * @param mixed $data
     * @param string $expectedResult
     */
    #[DataProvider('dataProviderEncodeData')]
    public function testEncodeData(mixed $data, string $expectedResult): void
    {
        $logBuilder = $this->getConnection()->getLogBuilder();
        $this->assertTrue(strcasecmp($expectedResult, $logBuilder->encodeData($data)) === 0);
    }

    public function testBsonLogValues(): void
    {
        $builder = $this->getConnection()->getLogBuilder();
        $encoded = $builder->encodeData([new \MongoDB\BSON\MinKey(), new \MongoDB\BSON\Decimal128('1.20')]);
        self::assertSame([\MongoDB\BSON\MinKey::class, \MongoDB\BSON\Decimal128::class . '(...)'], json_decode($encoded));
    }
}
