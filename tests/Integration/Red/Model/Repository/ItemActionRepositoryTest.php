<?php
declare(strict_types=1);
namespace Test\Integration\Repository;

use Test\AppRunner\AppRunner;

use Pes\Container\Container;

use Test\Integration\Red\Container\TestDbUpgradeContainerConfigurator;
use Test\Integration\Red\Container\TestHierarchyContainerConfigurator;

use Red\Model\Repository\ItemActionRepoInterface;
use Red\Model\Repository\ItemActionRepo;

use Red\Model\Entity\ItemAction;

/**
 * item_action: PK (item_id, editor_login_name), bez type_fk (viz SqlSources 03_create_item_actions.sql).
 */
class ItemActionRepositoryTest extends AppRunner {

    private const ITEM_PAPER = 'ia_test_111';
    private const ITEM_ARTICLE = 'ia_test_222';
    private const EDITOR_PAPER = 'ItemActionRepoTest_editor';
    private const EDITOR_ARTICLE = 'ItemActionRepoTest_chytry';

    /**
     *
     * @var ItemActionRepoInterface
     */
    private $itemActionRepo;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
    }

    protected function setUp(): void {

        $container =
                (new TestHierarchyContainerConfigurator())->configure(
                           (new TestDbUpgradeContainerConfigurator())->configure(new Container())
                        );


        $this->itemActionRepo = $container->get(ItemActionRepo::class);
        $this->deleteTestRows();
    }

    protected function tearDown(): void {
        $this->deleteTestRows();
    }

    private function deleteTestRows(): void {
        foreach ($this->itemActionRepo->findAll() as $entity) {
            $itemId = $entity->getItemId();
            if ($itemId === self::ITEM_PAPER || $itemId === self::ITEM_ARTICLE) {
                $this->itemActionRepo->remove($entity);
            }
        }
        $this->itemActionRepo->flush();
    }

    public function testSetUp() {
        $this->assertInstanceOf(ItemActionRepoInterface::class, $this->itemActionRepo);
    }

    public function testGetNonExisted() {
        $entity = $this->itemActionRepo->get('ghgug', 'neexistujici_editor');
        $this->assertNull($entity);

    }

    public function testFindAll() {
        $allEntities = $this->itemActionRepo->findAll();
        $this->assertIsArray($allEntities);
    }

    public function testSaveNew() {
        $itemAction = new ItemAction();
        $itemAction->setItemId(self::ITEM_PAPER);
        $itemAction->setEditorLoginName(self::EDITOR_PAPER);
        $this->itemActionRepo->add($itemAction);
        $itemAction = new ItemAction();
        $itemAction->setItemId(self::ITEM_ARTICLE);
        $itemAction->setEditorLoginName(self::EDITOR_ARTICLE);
        $this->itemActionRepo->add($itemAction);

        $this->itemActionRepo->flush();
        $saved = $this->itemActionRepo->get(self::ITEM_PAPER, self::EDITOR_PAPER);
        $this->assertInstanceOf(ItemAction::class, $saved);
        $saved2 = $this->itemActionRepo->get(self::ITEM_ARTICLE, self::EDITOR_ARTICLE);
        $this->assertInstanceOf(ItemAction::class, $saved2);

    }

    public function testGet() {
        $itemAction = new ItemAction();
        $itemAction->setItemId(self::ITEM_PAPER);
        $itemAction->setEditorLoginName(self::EDITOR_PAPER);
        $this->itemActionRepo->add($itemAction);
        $this->itemActionRepo->flush();

        $entity = $this->itemActionRepo->get(self::ITEM_PAPER, self::EDITOR_PAPER);
        $this->assertInstanceOf(ItemAction::class, $entity);
        $this->assertSame(self::EDITOR_PAPER, $entity->getEditorLoginName());
    }

}
