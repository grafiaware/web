<?php
declare(strict_types=1);

use Test\AppRunner\AppRunner;

use Pes\Container\Container;

use Test\Integration\Red\Container\TestDbUpgradeContainerConfigurator;
use Test\Integration\Red\Container\TestHierarchyContainerConfigurator;

use Pes\Database\Manipulator\Manipulator;

use Red\Model\Dao\Hierarchy\HierarchyAggregateReadonlyDao;

use Red\Model\Dao\MenuItemDao;
use Pes\Model\Context\ContextProviderInterface;
use Test\Integration\Red\Model\Context\ContextProviderMock;

use Pes\Model\RowData\RowDataInterface;

use Pes\Model\Dao\Exception\DaoForbiddenOperationException;

/**
 * Description of MenuItemDaoTest
 *
 * @author pes2704
 */
class MenuItemDaoTest extends AppRunner {

    private static $container;

    private static $initialState = [];

    /**
     *
     * @var MenuItemDao
     */
    private static $dao;

    private static $primaryKey;

    private static $contextProvider;

    private static $upd;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        $container =
                (new TestHierarchyContainerConfigurator())->configure(
                           (new TestDbUpgradeContainerConfigurator())->configure(new Container())
                        );
        self::$dao = $container->get(MenuItemDao::class);  // vždy nový objekt

        /** @var HierarchyAggregateReadonlyDao $hierarchy */
        $hierarchy = $container->get(HierarchyAggregateReadonlyDao::class);
        /** @var ContextProviderMock $contextProvider */
        self::$contextProvider = $container->get(ContextProviderInterface::class);  // získá ContextProviderMock - viz TestHierarchyContainerConfigurator aliasy

        // kontext pro čtení pomocí hierarchy - čte v editovatelném modu - načte i neaktivní node
        self::$contextProvider->forceShowOnlyPublished(false);
        $title='Tests Integration';
        try {
            $node = $hierarchy->getByTitleHelper(['lang_code_fk'=>'cs', 'title'=>$title]);
        } catch (\Throwable $e) {
            self::markTestSkipped('Red DB / seed Tests Integration není k dispozici: ' . $e->getMessage());
        }
        if (!isset($node)) {
            self::markTestSkipped('V DB chybí položka menu Tests Integration (cs).');
        }
        // vrací kontext na default hodnotu - jen publikované
        self::$contextProvider->forceShowOnlyPublished(true);

        //  node.uid, (COUNT(parent.uid) - 1) AS depth, node.left_node, node.right_node, node.parent_uid
        self::$primaryKey = ['lang_code_fk'=>'cs', 'uid_fk'=>$node['uid']];

        /** @var Manipulator $manipulator */
        $manipulator = $container->get(Manipulator::class);
        $sql = "
            SELECT
            lang_code_fk, uid_fk, api_module_fk, api_generator_fk, id, list, title, prettyuri, active
            FROM menu_item
            WHERE title='$title'";

        $statement = $manipulator->query($sql);
        $menuItemRow = $statement->fetch();
        self::$initialState['active ']= $menuItemRow['active'];
        // nastav neaktivní položku menu na aktivní
        if (!self::$initialState['active ']) {
            $lk = self::$primaryKey['lang_code_fk'];
            $ui = self::$primaryKey['uid_fk'];
            $sql = "
                UPDATE `menu_item`
                SET
                `active` = 1
                WHERE `lang_code_fk` = '$lk' AND `uid_fk` = '$ui'";

            $manipulator->exec($sql);
        }
    }
    public static function tearDownAfterClass(): void {
        if (!isset(self::$primaryKey, self::$initialState['active '])) {
            return;
        }
        // pokud položka před testem byla neaktivní, vrať položku do stavu neaktivní
        if (!self::$initialState['active ']) {        
            $container =
                (new TestHierarchyContainerConfigurator())->configure(
                           (new TestDbUpgradeContainerConfigurator())->configure(new Container())
                        );        
            /** @var Manipulator $manipulator */
            $manipulator = $container->get(Manipulator::class);        
            $lk = self::$primaryKey['lang_code_fk'];
            $ui = self::$primaryKey['uid_fk'];
            $sql = "
                UPDATE `menu_item`
                SET
                `active` = 0
                WHERE `lang_code_fk` = '$lk' AND `uid_fk` = '$ui'";

            $manipulator->exec($sql);
        }
    }
    protected function setUp(): void {
        self::$container =
                (new TestHierarchyContainerConfigurator())->configure(
                           (new TestDbUpgradeContainerConfigurator())->configure(new Container())
                        );

    }

    /**
     * Čte s kontextem (jen aktivní). Podmínkou celého testu je existence menu item s příslušných názvem (title) . viz setUp()
     * a to, že je tento item aktivní.
     */
    public function testGetExistingRow() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $this->assertInstanceOf(RowDataInterface::class, $menuItemRow, "Selhává dao->get() nebo položka pro test není aktivní.");
    }

    /**
     *
     */
    public function test8Columns() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $this->assertCount(9, $menuItemRow);
    }

    /**
     *
     */
    public function testUpdatePrettyuri() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        self::$upd = explode('/', $menuItemRow['prettyuri'])[0].'/'.date('Y-m-d H:i:s');
        $menuItemRow['prettyuri'] = self::$upd;
        $succ = self::$dao->update($menuItemRow);
        $this->assertTrue($succ);
    }

    /**
     *
     */
    public function testRereadPrettyUrl() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $this->assertStringStartsWith(self::$upd, $menuItemRow['prettyuri']);
        $menuItemRow['prettyuri'] = self::$upd;
        self::$dao->update($menuItemRow);
    }

    /**
     *
     */
    public function testInsertException() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $this->expectException(DaoForbiddenOperationException::class);
        self::$dao->insert($menuItemRow);
    }

    /**
     *
     */
    public function testDeleteException() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $this->expectException(DaoForbiddenOperationException::class);
        self::$dao->delete($menuItemRow);
    }

    /**
     * @doesNotPerformAssertions
     */
    public function testContext1deactivate() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $menuItemRow['active'] = 0;
        self::$dao->update($menuItemRow);
    }

    /**
     *
     */
    public function testContext2readInContext() {
        $menuItemRow = self::$dao->get(self::$primaryKey);
        $this->assertNull($menuItemRow);
    }

    /**
     *
     */
    public function testRestoreActive() {
        // vrácení původní hodnoty
        // kontext pro čtení pomocí hierarchy - čte v editovatelném modu - načte i neaktivní node
        self::$contextProvider->forceShowOnlyPublished(false);
        $menuItemRow = self::$dao->get(self::$primaryKey);

        $menuItemRow['active'] = self::$initialState['active '];
        self::$dao->update($menuItemRow);
        $this->setUp();
        self::$dao = self::$container->get(MenuItemDao::class);
        self::$contextProvider->forceShowOnlyPublished(false);  // znovu po setUp()
        $menuItemRowRereaded = self::$dao->get(self::$primaryKey);
        $this->assertEquals($menuItemRow, $menuItemRowRereaded);
        $this->assertEquals(self::$initialState['active '], $menuItemRowRereaded['active']);

    }    
}
