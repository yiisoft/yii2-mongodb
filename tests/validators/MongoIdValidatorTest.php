<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\validators;

use ArrayObject;
use PHPUnit\Framework\Attributes\Depends;
use MongoDB\BSON\ObjectID;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\mongodb\validators\MongoIdValidator;
use yiiunit\extensions\mongodb\TestCase;

final class MongoIdValidatorTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockApplication();
    }

    public function testValidateValue(): void
    {
        $validator = new MongoIdValidator();
        $this->assertFalse($validator->validate('id'));
        $this->assertFalse($validator->validate(42));
        $this->assertFalse($validator->validate([]));
        $this->assertFalse($validator->validate(null));
        $this->assertTrue($validator->validate(new ObjectID('4d3ed089fb60ab534684b7e9')));
        $this->assertTrue($validator->validate('4d3ed089fb60ab534684b7e9'));
    }

    public function testValidateAttribute(): void
    {
        $model = new MongoIdTestModel();
        $validator = new MongoIdValidator(['attributes' => ['id']]);
        $validators = $model->getValidators();
        self::assertInstanceOf(ArrayObject::class, $validators);
        $validators->append($validator);

        $model->id = 'id';
        $this->assertFalse($model->validate());
        $model->id = new ObjectID('4d3ed089fb60ab534684b7e9');
        $this->assertTrue($model->validate());
        $model->id = '4d3ed089fb60ab534684b7e9';
        $this->assertTrue($model->validate());
    }

    #[Depends('testValidateAttribute')]
    public function testConvertValue(): void
    {
        $model = new MongoIdTestModel();
        $validator = new MongoIdValidator(['attributes' => ['id']]);
        $validators = $model->getValidators();
        self::assertInstanceOf(ArrayObject::class, $validators);
        $validators->append($validator);

        $validator->forceFormat = null;
        $model->id = '4d3ed089fb60ab534684b7e9';
        self::assertTrue($model->validate());
        self::assertSame('4d3ed089fb60ab534684b7e9', $model->getAttributes()['id']);
        $model->id = new ObjectID('4d3ed089fb60ab534684b7e9');
        self::assertTrue($model->validate());
        self::assertEquals(new ObjectID('4d3ed089fb60ab534684b7e9'), $model->getAttributes()['id']);

        $validator->forceFormat = 'object';
        $model->id = '4d3ed089fb60ab534684b7e9';
        self::assertTrue($model->validate());
        self::assertEquals(new ObjectID('4d3ed089fb60ab534684b7e9'), $model->getAttributes()['id']);

        $validator->forceFormat = 'string';
        $model->id = new ObjectID('4d3ed089fb60ab534684b7e9');
        self::assertTrue($model->validate());
        self::assertSame('4d3ed089fb60ab534684b7e9', $model->getAttributes()['id']);
    }

    public function testUnknownOutputFormat(): void
    {
        $model = new MongoIdTestModel(['id' => new ObjectID()]);
        $validator = new MongoIdValidator(['forceFormat' => 'invalid']);
        $this->expectException(InvalidConfigException::class);
        $validator->validateAttribute($model, 'id');
    }
}

class MongoIdTestModel extends Model
{
    public string|ObjectID|null $id = null;
}
