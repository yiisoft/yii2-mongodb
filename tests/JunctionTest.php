<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use yii\db\ActiveQueryInterface;
use yii\mongodb\ActiveQuery;
use yii\mongodb\ActiveRecord;
use yii\mongodb\file\ActiveQuery as FileQuery;
use yii\mongodb\file\ActiveRecord as FileRecord;

final class JunctionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockApplication(['components' => ['mongodb' => $this->getConnection()]]);
    }

    protected function tearDown(): void
    {
        $this->dropCollection('folder');
        $this->dropFileCollection('asset');
        parent::tearDown();
    }

    public function testRelatedFoldersAndFiles(): void
    {
        $folders = Folder::getCollection();
        $root = $folders->insert(['name' => 'root']);
        $child = $folders->insert(['parent' => $root, 'name' => 'child']);
        $folders->insert(['parent' => $child, 'name' => 'grandchild']);
        $files = Asset::getCollection();
        $id = $files->insertFileContent('child file', ['folder' => $child]);
        $files->insertFileContent('attachment', ['parent' => $id]);
        $files->insertFileContent('root file', ['folder' => $root]);
        $folder = Folder::findOne($root);
        self::assertInstanceOf(Folder::class, $folder);
        $descendants = $folder->hasMany(Folder::class, ['parent' => '_id']);
        self::assertInstanceOf(ActiveQuery::class, $descendants);
        self::assertSame(['grandchild'], $descendants->via('children')->select(['name'])->column());
        $via = $folder->hasMany(Folder::class, ['parent' => '_id']);
        self::assertInstanceOf(ActiveQuery::class, $via);
        $via->via = new ActiveQuery(Folder::class, ['link' => ['parent' => '_id']]);
        self::assertSame(['grandchild'], $via->select(['name'])->column());
        $childFolder = Folder::findOne($child);
        self::assertInstanceOf(Folder::class, $childFolder);
        $siblings = $childFolder->hasMany(Folder::class, ['parent' => '_id']);
        self::assertInstanceOf(ActiveQuery::class, $siblings);
        self::assertSame(['child'], $siblings->via('ancestor')->select(['name'])->column());
        $query = $folder->hasMany(Asset::class, ['folder' => '_id']);
        self::assertInstanceOf(FileQuery::class, $query);
        $asset = $query->via('children')->with('owner')->one();
        self::assertInstanceOf(Asset::class, $asset);
        self::assertTrue($asset->isRelationPopulated('owner'));
        self::assertSame('child file', $asset->getFileContent());
        $ancestorFiles = $childFolder->hasMany(Asset::class, ['folder' => '_id']);
        self::assertInstanceOf(FileQuery::class, $ancestorFiles);
        $ancestorFile = $ancestorFiles->via('ancestor')->one();
        self::assertInstanceOf(Asset::class, $ancestorFile);
        self::assertSame('root file', $ancestorFile->getFileContent());
        $related = $childFolder->hasMany(Asset::class, ['parent' => '_id']);
        self::assertInstanceOf(FileQuery::class, $related);
        $related->via = new FileQuery(Asset::class, ['link' => ['folder' => '_id']]);
        $attachment = $related->one();
        self::assertInstanceOf(Asset::class, $attachment);
        self::assertSame('attachment', $attachment->getFileContent());
    }
}

/**
 * @property-read self[] $children
 * @property-read self|null $ancestor
 */
final class Folder extends ActiveRecord
{
    public function attributes(): array
    {
        return ['_id', 'parent', 'name'];
    }

    public function getChildren(): ActiveQueryInterface
    {
        return $this->hasMany(self::class, ['parent' => '_id']);
    }

    public function getAncestor(): ActiveQueryInterface
    {
        return $this->hasOne(self::class, ['_id' => 'parent']);
    }
}

/**
 * @property-read Folder|null $owner
 */
final class Asset extends FileRecord
{
    public function attributes(): array
    {
        return [...parent::attributes(), 'folder', 'parent'];
    }

    public function getOwner(): ActiveQueryInterface
    {
        return $this->hasOne(Folder::class, ['_id' => 'folder']);
    }
}
