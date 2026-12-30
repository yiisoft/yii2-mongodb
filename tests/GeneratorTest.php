<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use Yii;
use yii\mongodb\ActiveRecord;
use yii\mongodb\gii\model\Generator;
use yii\web\Application;
use yii\widgets\ActiveForm;

final class GeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->getConnection();
        $this->mockApplication(['components' => [
            'mongodb' => $db,
            'catalog' => $db,
            'request' => ['scriptFile' => __FILE__, 'scriptUrl' => '/index.php', 'cookieValidationKey' => 'test'],
            'assetManager' => ['basePath' => $this->ensureTestFilePath(), 'baseUrl' => '/assets'],
        ]], Application::class);
        Yii::setAlias('@generated', $this->getTestFilePath());
    }

    protected function tearDown(): void
    {
        Yii::setAlias('@generated', null);
        $this->dropCollection('catalog_items');
        parent::tearDown();
    }

    public function testGeneratedModelReadsAndWritesCollection(): void
    {
        $generator = new Generator([
            'ns' => 'generated',
            'collectionName' => 'catalog_items',
            'modelClass' => 'CatalogItem',
            'attributeList' => 'name, owner_id',
            'databaseName' => $this->getConnection()->getDefaultDatabaseName(),
            'db' => 'catalog',
        ]);
        self::assertTrue($generator->validate(), json_encode($generator->errors, JSON_THROW_ON_ERROR));
        [$file] = $generator->generate();
        self::assertSame($this->getTestFilePath() . '/CatalogItem.php', $file->path);
        self::assertTrue($file->save());
        require $file->path;
        $class = $generator->ns . '\\' . $generator->modelClass;
        self::assertTrue(is_subclass_of($class, ActiveRecord::class));
        $model = new $class();
        $model->setAttributes(['name' => 'book', 'owner_id' => 7]);
        self::assertSame('Owner ID', $model->getAttributeLabel('owner_id'));
        self::assertTrue($model->save());
        $row = $this->getConnection()->getCollection('catalog_items')->findOne(['owner_id' => 7]);
        self::assertIsArray($row);
        self::assertSame('book', $row['name']);
        self::assertContains('catalog_items', $generator->autoCompleteData()['collectionName']());
    }

    public function testDefaultModelAndForm(): void
    {
        $generator = new Generator(['ns' => 'generated', 'collectionName' => 'catalog_items']);
        self::assertTrue($generator->validate());
        [$file] = $generator->generate();
        self::assertStringContainsString('class CatalogItems extends', $file->content);
        self::assertStringContainsString("return 'catalog_items';", $file->content);
        self::assertContains('db', $generator->stickyAttributes());
        self::assertStringContainsString('MongoDB', $generator->getName());
        self::assertStringContainsString('ActiveRecord', $generator->getDescription());
        $form = new ActiveForm(['enableClientScript' => false]);
        try {
            $html = Yii::$app->view->renderFile($generator->formView(), compact('generator', 'form'));
        } finally {
            ob_end_clean();
        }
        foreach (['collectionName', 'databaseName', 'attributeList', 'modelClass', 'ns', 'baseClass', 'db', 'enableI18N', 'messageCategory'] as $name) {
            self::assertStringContainsString("[$name]", $html);
        }
        self::assertArrayHasKey('db', $generator->hints());
    }

    public function testInvalidConfiguration(): void
    {
        $generator = new Generator(['db' => 'unknown', 'ns' => 'unmapped', 'collectionName' => 'class']);
        self::assertFalse($generator->validate());
        foreach (['db', 'ns', 'collectionName'] as $name) {
            self::assertTrue($generator->hasErrors($name));
        }
        self::assertSame([], $generator->autoCompleteData());
        $generator->db = 'request';
        $generator->modelClass = 'function';
        self::assertFalse($generator->validate());
        self::assertTrue($generator->hasErrors('modelClass'));
        self::assertTrue($generator->hasErrors('db'));
    }
}
