<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb;

use PHPUnit\Framework\Attributes\Depends;
use Yii;
use yii\base\InvalidConfigException;
use yii\helpers\FileHelper;
use yii\helpers\VarDumper;
use yii\mongodb\ActiveFixture;
use yiiunit\extensions\mongodb\data\ar\Customer;

final class ActiveFixtureTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockApplication();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection(Customer::collectionName());
        FileHelper::removeDirectory(Yii::getAlias('@runtime/fixtures'));

        parent::tearDown();
    }

    // Tests :

    public function testLoadCollection(): void
    {
        $fixture = $this->getMockBuilder(ActiveFixture::class)
            ->setConstructorArgs([
                [
                    'db' => $this->getConnection(),
                    'collectionName' => Customer::collectionName()
                ]
            ])
            ->onlyMethods(['getData'])
            ->getMock();
        $fixture->expects($this->once())->method('getData')->willReturn([
            ['name' => 'name1'],
            ['name' => 'name2'],
        ]);

        $fixture->load();

        $rows = $this->findAll($this->getConnection()->getCollection(Customer::collectionName()));
        $this->assertCount(2, $rows);
    }

    public function testLoadClass(): void
    {
        $fixture = $this->getMockBuilder(ActiveFixture::class)
            ->setConstructorArgs([
                [
                    'db' => $this->getConnection(),
                    'modelClass' => Customer::class
                ]
            ])
            ->onlyMethods(['getData'])
            ->getMock();
        $fixture->expects($this->once())->method('getData')->willReturn([
            'customer1' => ['name' => 'name1'],
            ['name' => 'name2'],
        ]);

        $fixture->load();

        $rows = $this->findAll($this->getConnection()->getCollection(Customer::collectionName()));
        $this->assertCount(2, $rows);

        $previousDb = Customer::$db;
        Customer::$db = $this->getConnection();
        try {
            $customer = $fixture->getModel('customer1');
        } finally {
            Customer::$db = $previousDb;
        }
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('name1', $customer->name);
        self::assertEquals($customer->_id, $fixture->data['customer1']['_id']);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/pull/40
     */
    #[Depends('testLoadCollection')]
    public function testLoadEmptyData(): void
    {
        $fixture = $this->getMockBuilder(ActiveFixture::class)
            ->setConstructorArgs([
                [
                    'db' => $this->getConnection(),
                    'collectionName' => Customer::collectionName()
                ]
            ])
            ->onlyMethods(['getData'])
            ->getMock();
        $fixture->expects($this->once())->method('getData')->willReturn([
            // empty
        ]);

        $fixture->load(); // should be no error

        $rows = $this->findAll($this->getConnection()->getCollection(Customer::collectionName()));
        $this->assertEmpty($rows);
    }

    /**
     * @see https://github.com/yiisoft/yii2-mongodb/issues/145
     */
    #[Depends('testLoadCollection')]
    public function testDefaultDataFile(): void
    {
        $db = $this->getConnection();

        $fixturePath = Yii::getAlias('@runtime/fixtures');
        $fixtureDataPath = $fixturePath . DIRECTORY_SEPARATOR . 'data';
        FileHelper::createDirectory($fixtureDataPath);

        $className = 'TestFixture_' . sha1(get_class($this));
        $classDefinition = <<<PHP
<?php

class {$className} extends \yii\mongodb\ActiveFixture
{
}
PHP;

        $classFile = $fixturePath . DIRECTORY_SEPARATOR . $className . '.php';
        file_put_contents($classFile, $classDefinition);
        require_once($classFile);

        $fixtureData = [
            ['name' => 'name1'],
            ['name' => 'name2'],
        ];
        $fixtureDataFile = $fixtureDataPath . DIRECTORY_SEPARATOR . Customer::collectionName() . '.php';
        $fixtureDataContent = '<?php return ' . VarDumper::export($fixtureData) . ';';
        file_put_contents($fixtureDataFile, $fixtureDataContent);

        $fixtureData = [
            ['name' => 'name1'],
            ['name' => 'name2'],
            ['name' => 'name3'],
        ];
        $fixtureDataFile = $fixtureDataPath . DIRECTORY_SEPARATOR . $db->getDefaultDatabaseName() . '.' . Customer::collectionName() . '.php';
        $fixtureDataContent = '<?php return ' . VarDumper::export($fixtureData) . ';';
        file_put_contents($fixtureDataFile, $fixtureDataContent);


        $fixture = new $className([
            'db' => $db,
            'collectionName' => Customer::collectionName(),
        ]);
        self::assertInstanceOf(ActiveFixture::class, $fixture);
        $fixture->load();
        $rows = $this->findAll($this->getConnection()->getCollection(Customer::collectionName()));
        $this->assertCount(2, $rows);

        $fixture = new $className([
            'db' => $db,
            'collectionName' => [
                $db->getDefaultDatabaseName(),
                Customer::collectionName()
            ],
        ]);
        self::assertInstanceOf(ActiveFixture::class, $fixture);
        $fixture->load();
        $rows = $this->findAll($this->getConnection()->getCollection(Customer::collectionName()));
        $this->assertCount(3, $rows);
    }

    public function testExplicitDataFile(): void
    {
        $path = $this->ensureTestFilePath() . '/fixture.php';
        file_put_contents($path, "<?php return [['name' => 'sample']];");
        $fixture = new ActiveFixture(['db' => $this->getConnection(), 'collectionName' => 'customer', 'dataFile' => $path]);
        $fixture->load();
        self::assertSame(1, $this->getConnection()->getCollection('customer')->count(['name' => 'sample']));
    }

    public function testMissingCollection(): void
    {
        $this->expectException(InvalidConfigException::class);
        new ActiveFixture(['db' => $this->getConnection()]);
    }
}
