<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\mongodb\rbac;

use yii\base\InvalidCallException;
use yii\base\InvalidParamException;
use yii\caching\ArrayCache;
use yii\rbac\Item;
use yii\rbac\Permission;
use yii\rbac\Role;
use yii\mongodb\rbac\MongoDbManager;
use yiiunit\extensions\mongodb\data\rbac\ActionRule;
use yiiunit\extensions\mongodb\data\rbac\AuthorRule;
use yiiunit\extensions\mongodb\TestCase;
use yii\rbac\Rule;

final class MongoDbManagerTest extends TestCase
{
    /**
     * @var MongoDbManager
     */
    protected MongoDbManager $auth;


    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->auth = $this->createManager();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dropCollection('auth_item');
        $this->dropCollection('auth_assignment');
        $this->dropCollection('auth_rule');
        parent::tearDown();
    }

    /**
     * @return MongoDbManager
     */
    protected function createManager(): MongoDbManager
    {
        return new MongoDbManager(['db' => $this->getConnection()]);
    }

    // Tests :
    public function testCachedHierarchyAndRevocation(): void
    {
        $config = ['db' => $this->getConnection(), 'cache' => new ArrayCache()];
        $auth = new MongoDbManager($config);
        $role = $auth->createRole('reader');
        $permission = $auth->createPermission('view');
        $rule = new ActionRule();
        $permission->ruleName = $rule->name;
        $auth->add($rule);
        $auth->add($role);
        $auth->add($permission);
        $auth->addChild($role, $permission);
        $auth->assign($role, 17);
        self::assertTrue($auth->checkAccess(17, 'view', ['action' => 'read']));
        $cached = new MongoDbManager($config);
        self::assertFalse($cached->checkAccess(17, 'view', ['action' => 'write']));
        self::assertFalse($cached->checkAccess(17, 'missing'));
        self::assertFalse($cached->checkAccess(18, 'view', ['action' => 'read']));
        self::assertArrayHasKey($rule->name, $cached->getRules());
        self::assertNotNull($cached->getRole('reader'));
        self::assertTrue($cached->hasChild($role, $permission));
        self::assertTrue($cached->removeChild($role, $permission));
        self::assertFalse($cached->hasChild($role, $permission));
        self::assertFalse($cached->checkAccess(17, 'view', ['action' => 'read']));
        $cached->addChild($role, $permission);
        self::assertTrue($cached->removeChildren($role));
        self::assertSame([], $cached->getPermissionsByRole('reader'));
        self::assertSame('reader', $cached->getAssignment('reader', 17)?->roleName);
        self::assertTrue($cached->revoke($role, 17));
        self::assertNull($cached->getAssignment('reader', 17));
        $cached->assign($role, 17);
        self::assertTrue($cached->revokeAll(17));
        self::assertSame([], $cached->getPermissionsByUser(17));
    }

    public function testEmptyAssignmentQueries(): void
    {
        $role = $this->auth->createRole('reader');
        $this->auth->removeAllRoles();
        self::assertFalse($this->auth->revoke($role, ''));
        self::assertFalse($this->auth->revokeAll(''));
        self::assertNull($this->auth->getAssignment('reader', ''));
        self::assertSame([], $this->auth->getPermissionsByUser(''));
        self::assertSame([], $this->auth->getRolesByUser(''));
        self::assertSame([], $this->auth->getUserIdsByRole(''));
        $this->expectException(InvalidParamException::class);
        $this->auth->getChildRoles('missing');
    }

    public function testRoleCannotBeItsOwnParent(): void
    {
        $role = $this->auth->createRole('admin');
        $this->expectException(InvalidParamException::class);
        $this->auth->addChild($role, $role);
    }

    public function testPermissionCannotContainRole(): void
    {
        $this->expectException(InvalidParamException::class);
        $this->auth->addChild($this->auth->createPermission('view'), $this->auth->createRole('reader'));
    }

    public function testInvalidHierarchy(): void
    {
        $parent = $this->auth->createRole('parent');
        $child = $this->auth->createRole('child');
        $this->auth->add($parent);
        $this->auth->add($child);
        $this->auth->addChild($parent, $child);
        $this->expectException(InvalidCallException::class);
        $this->auth->addChild($child, $parent);
    }


    public function testCreateRole(): void
    {
        $role = $this->auth->createRole('admin');
        self::assertSame(Role::class, $role::class);
        $this->assertEquals(Item::TYPE_ROLE, $role->type);
        $this->assertEquals('admin', $role->name);
    }

    public function testCreatePermission(): void
    {
        $permission = $this->auth->createPermission('edit post');
        self::assertSame(Permission::class, $permission::class);
        $this->assertEquals(Item::TYPE_PERMISSION, $permission->type);
        $this->assertEquals('edit post', $permission->name);
    }

    public function testAdd(): void
    {
        $role = $this->auth->createRole('admin');
        $role->description = 'administrator';
        $this->assertTrue($this->auth->add($role));

        $permission = $this->auth->createPermission('edit post');
        $permission->description = 'edit a post';
        $this->assertTrue($this->auth->add($permission));

        $rule = new AuthorRule(['name' => 'is author', 'reallyReally' => true]);
        $this->assertTrue($this->auth->add($rule));

        // todo: check duplication of name
    }

    public function testGetChildren(): void
    {
        $user = $this->auth->createRole('user');
        $this->auth->add($user);
        $this->assertCount(0, $this->auth->getChildren($user->name));

        $changeName = $this->auth->createPermission('changeName');
        $this->auth->add($changeName);
        $this->auth->addChild($user, $changeName);
        $this->assertCount(1, $this->auth->getChildren($user->name));
    }

    public function testGetRule(): void
    {
        $this->prepareData();

        $rule = $this->auth->getRule('isAuthor');
        $this->assertInstanceOf(Rule::class, $rule);
        $this->assertEquals('isAuthor', $rule->name);

        $rule = $this->auth->getRule('nonExisting');
        $this->assertNull($rule);
    }

    public function testAddRule(): void
    {
        $this->prepareData();

        $ruleName = 'isReallyReallyAuthor';
        $rule = new AuthorRule(['name' => $ruleName, 'reallyReally' => true]);
        $this->auth->add($rule);

        $rule = $this->auth->getRule($ruleName);
        self::assertInstanceOf(AuthorRule::class, $rule);
        $this->assertEquals($ruleName, $rule->name);
        $this->assertEquals(true, $rule->reallyReally);
    }

    public function testUpdateRule(): void
    {
        $this->prepareData();

        $rule = $this->auth->getRule('isAuthor');
        self::assertInstanceOf(AuthorRule::class, $rule);
        $rule->name = 'newName';
        $rule->reallyReally = false;
        $this->auth->update('isAuthor', $rule);

        $rule = $this->auth->getRule('isAuthor');
        $this->assertEquals(null, $rule);

        $rule = $this->auth->getRule('newName');
        self::assertInstanceOf(AuthorRule::class, $rule);
        $this->assertEquals('newName', $rule->name);
        $this->assertEquals(false, $rule->reallyReally);

        $rule->reallyReally = true;
        $this->auth->update('newName', $rule);

        $rule = $this->auth->getRule('newName');
        self::assertInstanceOf(AuthorRule::class, $rule);
        $this->assertEquals(true, $rule->reallyReally);

        $item = $this->auth->getPermission('createPost');
        self::assertNotNull($item);
        $item->name = 'new createPost';
        $this->auth->update('createPost', $item);

        $item = $this->auth->getPermission('createPost');
        $this->assertEquals(null, $item);

        $item = $this->auth->getPermission('new createPost');
        self::assertNotNull($item);
        $this->assertEquals('new createPost', $item->name);
    }

    public function testGetRules(): void
    {
        $this->prepareData();

        $rule = new AuthorRule(['name' => 'isReallyReallyAuthor', 'reallyReally' => true]);
        $this->auth->add($rule);

        $rules = $this->auth->getRules();

        $ruleNames = [];
        foreach ($rules as $rule) {
            $ruleNames[] = $rule->name;
        }

        $this->assertContains('isReallyReallyAuthor', $ruleNames);
        $this->assertContains('isAuthor', $ruleNames);
    }

    public function testRemoveRule(): void
    {
        $this->prepareData();

        $rule = $this->auth->getRule('isAuthor');
        self::assertNotNull($rule);
        $this->auth->remove($rule);
        $rules = $this->auth->getRules();

        $this->assertEmpty($rules);

        $permission = $this->auth->getPermission('createPost');
        self::assertNotNull($permission);
        $this->auth->remove($permission);
        $item = $this->auth->getPermission('createPost');
        $this->assertNull($item);
    }

    public function testCheckAccess(): void
    {
        $this->prepareData();

        $testSuites = [
            'reader A' => [
                'createPost' => false,
                'readPost' => true,
                'updatePost' => false,
                'updateAnyPost' => false,
            ],
            'author B' => [
                'createPost' => true,
                'readPost' => true,
                'updatePost' => true,
                'deletePost' => true,
                'updateAnyPost' => false,
            ],
            'admin C' => [
                'createPost' => true,
                'readPost' => true,
                'updatePost' => false,
                'updateAnyPost' => true,
                'blablabla' => false,
                '' => false,
            ],
        ];

        $params = ['authorID' => 'author B'];

        foreach ($testSuites as $user => $tests) {
            foreach ($tests as $permission => $result) {
                $this->assertEquals($result, $this->auth->checkAccess($user, $permission, $params), "Checking $user can $permission");
            }
        }
    }

    protected function prepareData(): void
    {
        $rule = new AuthorRule();
        $this->auth->add($rule);

        $uniqueTrait = $this->auth->createPermission('Fast Metabolism');
        $uniqueTrait->description = 'Your metabolic rate is twice normal. This means that you are much less resistant to radiation and poison, but your body heals faster.';
        $this->auth->add($uniqueTrait);

        $createPost = $this->auth->createPermission('createPost');
        $createPost->description = 'create a post';
        $this->auth->add($createPost);

        $readPost = $this->auth->createPermission('readPost');
        $readPost->description = 'read a post';
        $this->auth->add($readPost);

        $deletePost = $this->auth->createPermission('deletePost');
        $deletePost->description = 'delete a post';
        $this->auth->add($deletePost);

        $updatePost = $this->auth->createPermission('updatePost');
        $updatePost->description = 'update a post';
        $updatePost->ruleName = $rule->name;
        $this->auth->add($updatePost);

        $updateAnyPost = $this->auth->createPermission('updateAnyPost');
        $updateAnyPost->description = 'update any post';
        $this->auth->add($updateAnyPost);

        $withoutChildren = $this->auth->createRole('withoutChildren');
        $this->auth->add($withoutChildren);

        $reader = $this->auth->createRole('reader');
        $this->auth->add($reader);
        $this->auth->addChild($reader, $readPost);

        $author = $this->auth->createRole('author');
        $this->auth->add($author);
        $this->auth->addChild($author, $createPost);
        $this->auth->addChild($author, $updatePost);
        $this->auth->addChild($author, $reader);

        $admin = $this->auth->createRole('admin');
        $this->auth->add($admin);
        $this->auth->addChild($admin, $author);
        $this->auth->addChild($admin, $updateAnyPost);

        $this->auth->assign($uniqueTrait, 'reader A');

        $this->auth->assign($reader, 'reader A');
        $this->auth->assign($author, 'author B');
        $this->auth->assign($deletePost, 'author B');
        $this->auth->assign($admin, 'admin C');
    }

    public function testGetPermissionsByRole(): void
    {
        $this->prepareData();
        $permissions = $this->auth->getPermissionsByRole('admin');
        $expectedPermissions = ['createPost', 'updatePost', 'readPost', 'updateAnyPost'];
        $this->assertSameSize($expectedPermissions, $permissions);
        foreach ($expectedPermissions as $permissionName) {
            self::assertSame($permissionName, $permissions[$permissionName]->name);
        }
    }

    public function testGetPermissionsByUser(): void
    {
        $this->prepareData();
        $permissions = $this->auth->getPermissionsByUser('author B');
        $expectedPermissions = ['deletePost', 'createPost', 'updatePost', 'readPost'];
        $this->assertSameSize($expectedPermissions, $permissions);
        foreach ($expectedPermissions as $permissionName) {
            self::assertSame($permissionName, $permissions[$permissionName]->name);
        }
    }

    public function testGetRolesByUser(): void
    {
        $this->prepareData();
        $reader = $this->auth->getRole('reader');
        self::assertNotNull($reader);
        $this->auth->assign($reader, 0);
        $this->auth->assign($reader, 123);

        $roles = $this->auth->getRolesByUser('reader A');
        self::assertInstanceOf(Role::class, reset($roles));
        $this->assertEquals($roles['reader']->name, 'reader');

        $roles = $this->auth->getRolesByUser(0);
        self::assertInstanceOf(Role::class, reset($roles));
        $this->assertEquals($roles['reader']->name, 'reader');

        $roles = $this->auth->getRolesByUser(123);
        self::assertInstanceOf(Role::class, reset($roles));
        $this->assertEquals($roles['reader']->name, 'reader');

        $this->auth->defaultRoles = ['testDefaultRole'];
        $roles = $this->auth->getRolesByUser('default');

        self::assertInstanceOf(Role::class, reset($roles));
        $this->assertEquals($roles['testDefaultRole']->name, 'testDefaultRole');
    }

    public function testGetChildRoles(): void
    {
        $this->prepareData();

        $roles = $this->auth->getChildRoles('withoutChildren');
        $this->assertCount(1, $roles);
        $this->assertSame('withoutChildren', reset($roles)->name);

        $roles = $this->auth->getChildRoles('reader');
        $this->assertCount(1, $roles);
        $this->assertSame('reader', reset($roles)->name);

        $roles = $this->auth->getChildRoles('author');
        $this->assertCount(2, $roles);
        $this->assertArrayHasKey('author', $roles);
        $this->assertArrayHasKey('reader', $roles);

        $roles = $this->auth->getChildRoles('admin');
        $this->assertCount(3, $roles);
        $this->assertArrayHasKey('admin', $roles);
        $this->assertArrayHasKey('author', $roles);
        $this->assertArrayHasKey('reader', $roles);
    }

    public function testAssignMultipleRoles(): void
    {
        $this->prepareData();

        $reader = $this->auth->getRole('reader');
        $author = $this->auth->getRole('author');
        self::assertNotNull($reader);
        self::assertNotNull($author);
        $this->auth->assign($reader, 'readingAuthor');
        $this->auth->assign($author, 'readingAuthor');

        $this->auth = $this->createManager();

        $roles = $this->auth->getRolesByUser('readingAuthor');
        $roleNames = [];
        foreach ($roles as $role) {
            $roleNames[] = $role->name;
        }

        $this->assertContains('reader', $roleNames, 'Roles should contain reader. Currently it has: ' . implode(', ', $roleNames));
        $this->assertContains('author', $roleNames, 'Roles should contain author. Currently it has: ' . implode(', ', $roleNames));
    }

    public function testAssignmentsToIntegerId(): void
    {
        $this->prepareData();

        $reader = $this->auth->getRole('reader');
        $author = $this->auth->getRole('author');
        self::assertNotNull($reader);
        self::assertNotNull($author);
        $this->auth->assign($reader, 42);
        $this->auth->assign($author, 1337);
        $this->auth->assign($reader, 1337);

        $this->auth = $this->createManager();

        $this->assertEquals(0, count($this->auth->getAssignments(0)));
        $this->assertEquals(1, count($this->auth->getAssignments(42)));
        $this->assertEquals(2, count($this->auth->getAssignments(1337)));
    }

    public function testGetAssignmentsByRole(): void
    {
        $this->prepareData();
        $reader = $this->auth->getRole('reader');
        self::assertNotNull($reader);
        $this->auth->assign($reader, 123);

        $this->auth = $this->createManager();

        $this->assertEquals([], $this->auth->getUserIdsByRole('nonexisting'));
        self::assertEqualsCanonicalizing(['reader A', '123'], $this->auth->getUserIdsByRole('reader'));
        $this->assertEquals(['author B'], $this->auth->getUserIdsByRole('author'));
        $this->assertEquals(['admin C'], $this->auth->getUserIdsByRole('admin'));
    }

    public function testCanAddChild(): void
    {
        $this->prepareData();

        $author = $this->auth->createRole('author');
        $reader = $this->auth->createRole('reader');

        $this->assertTrue($this->auth->canAddChild($author, $reader));
        $this->assertFalse($this->auth->canAddChild($reader, $author));
    }


    public function testRemoveAllRules(): void
    {
        $this->prepareData();

        $this->auth->removeAllRules();

        $this->assertEmpty($this->auth->getRules());

        $this->assertNotEmpty($this->auth->getRoles());
        $this->assertNotEmpty($this->auth->getPermissions());
    }

    public function testRemoveAllRoles(): void
    {
        $this->prepareData();

        $this->auth->removeAllRoles();

        $this->assertEmpty($this->auth->getRoles());

        $this->assertNotEmpty($this->auth->getRules());
        $this->assertNotEmpty($this->auth->getPermissions());
    }

    public function testRemoveAllPermissions(): void
    {
        $this->prepareData();

        $this->auth->removeAllPermissions();

        $this->assertEmpty($this->auth->getPermissions());

        $this->assertNotEmpty($this->auth->getRules());
        $this->assertNotEmpty($this->auth->getRoles());
    }

    public function testAssignRule(): void
    {
        $auth = $this->auth;
        $userId = 3;

        $auth->removeAll();
        $role = $auth->createRole('Admin');
        $auth->add($role);
        $auth->assign($role, $userId);
        $this->assertTrue($auth->checkAccess($userId, 'Admin'));

        // with normal register rule
        $auth->removeAll();
        $rule = new ActionRule();
        $auth->add($rule);
        $role = $auth->createRole('Reader');
        $role->ruleName = $rule->name;
        $auth->add($role);
        $auth->assign($role, $userId);
        $this->assertTrue($auth->checkAccess($userId, 'Reader', ['action' => 'read']));
        $this->assertFalse($auth->checkAccess($userId, 'Reader', ['action' => 'write']));

        // using rule class name
        $auth->removeAll();
        $role = $auth->createRole('Reader');
        $role->ruleName = 'yiiunit\extensions\mongodb\data\rbac\ActionRule';
        $auth->add($role);
        $auth->assign($role, $userId);
        $this->assertTrue($auth->checkAccess($userId, 'Reader', ['action' => 'read']));
        $this->assertFalse($auth->checkAccess($userId, 'Reader', ['action' => 'write']));

        // using DI
        \Yii::$container->set('write_rule', ['class' => 'yiiunit\extensions\mongodb\data\rbac\ActionRule', 'action' => 'write']);
        \Yii::$container->set('delete_rule', ['class' => 'yiiunit\extensions\mongodb\data\rbac\ActionRule', 'action' => 'delete']);
        \Yii::$container->set('all_rule', ['class' => 'yiiunit\extensions\mongodb\data\rbac\ActionRule', 'action' => 'all']);

        $role = $auth->createRole('Writer');
        $role->ruleName = 'write_rule';
        $auth->add($role);
        $auth->assign($role, $userId);
        $this->assertTrue($auth->checkAccess($userId, 'Writer', ['action' => 'write']));
        $this->assertFalse($auth->checkAccess($userId, 'Writer', ['action' => 'update']));

        $role = $auth->createRole('Deleter');
        $role->ruleName = 'delete_rule';
        $auth->add($role);
        $auth->assign($role, $userId);
        $this->assertTrue($auth->checkAccess($userId, 'Deleter', ['action' => 'delete']));
        $this->assertFalse($auth->checkAccess($userId, 'Deleter', ['action' => 'update']));

        $role = $auth->createRole('Author');
        $role->ruleName = 'all_rule';
        $auth->add($role);
        $auth->assign($role, $userId);
        $this->assertTrue($auth->checkAccess($userId, 'Author', ['action' => 'update']));

        // update role and rule
        $role = $auth->getRole('Reader');
        self::assertNotNull($role);
        $role->name = 'AdminPost';
        $role->ruleName = 'all_rule';
        $auth->update('Reader', $role);
        $this->assertTrue($auth->checkAccess($userId, 'AdminPost', ['action' => 'print']));
    }

    public function testInvalidateCache(): void
    {
        $auth = $this->auth;
        $cache = new ArrayCache();
        $auth->cache = $cache;
        $this->prepareData();

        $auth->loadFromCache();
        $auth->getRule('reader');
        $auth->invalidateCache();

        $this->assertFalse($cache->exists($auth->cacheKey));
    }
}
