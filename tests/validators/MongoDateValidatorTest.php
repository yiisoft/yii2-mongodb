<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\validators;

use MongoDB\BSON\UTCDateTime;
use yii\base\Model;
use yii\mongodb\validators\MongoDateValidator;
use yiiunit\extensions\mongodb\TestCase;

final class MongoDateValidatorTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockApplication();
        date_default_timezone_set('UTC');
    }

    public function testValidateValue(): void
    {
        $validator = new MongoDateValidator();
        $this->assertFalse($validator->validate('string'));
        $this->assertTrue($validator->validate(new UTCDateTime(time() * 1000)));
    }

    public function testValidateAttribute(): void
    {
        $model = new MongoDateTestModel();

        $model->date = 'string';
        $this->assertFalse($model->validate());
        $model->date = new UTCDateTime(time() * 1000);
        $this->assertTrue($model->validate());
    }

    public function testMongoDateAttribute(): void
    {
        $model = new MongoDateTestModel();

        $model->date = '05/08/2015';
        $this->assertTrue($model->validate());
        self::assertInstanceOf(UTCDateTime::class, $model->mongoDate);
        $this->assertEquals('2015-05-08', $model->mongoDate->toDateTime()->format('Y-m-d'));

        $model->date = $model->mongoDate;
        $this->assertTrue($model->validate());
        $this->assertEquals('2015-05-08', $model->mongoDate->toDateTime()->format('Y-m-d'));
    }
}

class MongoDateTestModel extends Model
{
    public string|UTCDateTime|null $date = null;
    public int|UTCDateTime|null $mongoDate = null;

    public function rules(): array
    {
        return [
            ['date', MongoDateValidator::class, 'format' => 'MM/dd/yyyy', 'mongoDateAttribute' => 'mongoDate']
        ];
    }
}
