<?php
declare(strict_types=1);
namespace Test\Integration\Red\ModelRepository;

use Test\AppRunner\AppRunner;

use Pes\Container\Container;

use Test\Integration\Red\Container\TestDbUpgradeContainerConfigurator;
use Test\Integration\Red\Container\TestHierarchyContainerConfigurator;

use Red\Model\Dao\Hierarchy\HierarchyAggregateReadonlyDao;
use Red\Model\Repository\HierarchyJoinMenuItemRepo;
use Red\Model\Entity\HierarchyAggregateInterface;

/**
 * Description of MenuItemPaperRepositoryTest
 *
 * @author pes2704
 */
class HierarchyAggregateRepositoryTest extends AppRunner {

    private $container;

    /**
     *
     * @var HierarchyJoinMenuItemRepo
     */
    private $hirerchyAggRepo;

    private static $title;
    private static $langCode;
    private static $uid;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        $container =
                (new TestHierarchyContainerConfigurator())->configure(
                           (new TestDbUpgradeContainerConfigurator())->configure(new Container())
                        );
        self::$title = 'Tests Integration';
        self::$langCode = 'cs';
        /** @var HierarchyAggregateReadonlyDao $hierarchyDao */
        $hierarchyDao = $container->get(HierarchyAggregateReadonlyDao::class);
        try {
            $node = $hierarchyDao->getByTitleHelper(['lang_code_fk'=>'cs', 'title'=> self::$title]);
        } catch (\Throwable $e) {
            self::markTestSkipped('Red DB / seed Tests Integration není k dispozici: ' . $e->getMessage());
        }
        if (!isset($node)) {
            self::markTestSkipped('V DB chybí položka menu Tests Integration (cs).');
        }
        self::$uid = $node['uid'];
   }

    protected function setUp(): void {
        $this->container =
                (new TestHierarchyContainerConfigurator())->configure(
                           (new TestDbUpgradeContainerConfigurator())->configure(new Container())
                        );
        $this->hirerchyAggRepo = $this->container->get(HierarchyJoinMenuItemRepo::class);

    }

    public function tearDown(): void {
        $this->hirerchyAggRepo->flush();
    }

    public function testSetUp() {
        $this->assertInstanceOf(HierarchyJoinMenuItemRepo::class, $this->hirerchyAggRepo);
    }

    public function testGet() {
        $entity = $this->hirerchyAggRepo->get(self::$langCode, self::$uid);
        $this->assertInstanceOf(HierarchyAggregateInterface::class, $entity);
        $this->assertEquals(self::$title, $entity->getMenuItem()->getTitle());
    }

    public function testUpdateChildMenuItem() {
        $entity = $this->hirerchyAggRepo->get(self::$langCode, self::$uid);
        $this->assertInstanceOf(HierarchyAggregateInterface::class, $entity);
        $entity->getMenuItem()->setTitle('Tests Integration HierarchyAggregateRepositoryTest');
    }

    public function testAfterUpdateHierarchy() {
        $entity = $this->hirerchyAggRepo->get(self::$langCode, self::$uid);
        $this->assertInstanceOf(HierarchyAggregateInterface::class, $entity);
        $this->assertStringStartsWith(self::$title, $entity->getMenuItem()->getTitle());
        $entity->getMenuItem()->setTitle(self::$title);
    }

    /**
     * Tento test je tady proto, aby došlo k zápisu
     */
    public function testAfterUpdate2Hierarchy() {
        $entity = $this->hirerchyAggRepo->get(self::$langCode, self::$uid);
        $this->assertInstanceOf(HierarchyAggregateInterface::class, $entity);
        $this->assertEquals(self::$title, $entity->getMenuItem()->getTitle());
    }
}
