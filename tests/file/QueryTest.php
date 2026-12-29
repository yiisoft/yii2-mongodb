<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\file;

use PHPUnit\Framework\Attributes\Group;
use yii\mongodb\file\Download;
use yii\mongodb\file\Query;
use yiiunit\extensions\mongodb\TestCase;

#[Group('file')]
final class QueryTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestRows();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropFileCollection();
        parent::tearDown();
    }

    /**
     * Sets up test rows.
     */
    protected function setUpTestRows(): void
    {
        $collection = $this->getConnection()->getFileCollection();
        for ($i = 1; $i <= 10; $i++) {
            $collection->insertFileContent('content' . $i, [
                'filename' => 'name' . $i,
                'file_index' => $i,
            ]);
        }
    }

    // Tests :

    public function testAll(): void
    {
        $connection = $this->getConnection();
        $query = new Query();
        $rows = $query->from('fs')->all($connection);
        $this->assertEquals(10, count($rows));
    }

    public function testOne(): void
    {
        $connection = $this->getConnection();
        $query = new Query();
        $row = $query->from('fs')->one($connection);
        $this->assertTrue(is_array($row));
        self::assertInstanceOf(Download::class, $row['file']);
    }

    public function testDirectMatch(): void
    {
        $connection = $this->getConnection();
        $query = new Query();
        $rows = $query->from('fs')
            ->where(['file_index' => 5])
            ->all($connection);
        $this->assertEquals(1, count($rows));

        $file = $rows[0];
        $this->assertEquals('name5', $file['filename']);
    }
}
