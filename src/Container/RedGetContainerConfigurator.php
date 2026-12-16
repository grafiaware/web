<?php
namespace Container;

use Site\ConfigurationCache;

// kontejner
use Pes\Container\ContainerConfiguratorAbstract;
use Pes\Container\Container;
use Psr\Container\ContainerInterface;   // pro parametr closure function(ContainerInterface $c) {}

// controller
use Red\Middleware\Redactor\Controler\ComponentStaticControler;
use Red\Middleware\Redactor\Controler\ComponentRedControler;
use Red\Middleware\Redactor\Controler\TemplateControler;
use Red\Middleware\Redactor\Controler\HierarchyControler; // jen konstanty třídy
use Red\Middleware\Redactor\Controler\MenuControler;

// configuration
use Configuration\ComponentConfiguration;
use Configuration\ComponentConfigurationInterface;
use Configuration\TemplateControlerConfiguration;
use Configuration\TemplateControlerConfigurationInterface;

// logger
use Pes\Logger\FileLogger;

// renderer kontejner
use Container\RendererContainerConfigurator;

// template renderer container
use Pes\View\Renderer\Container\TemplateRendererContainer;

// template + renderer
use Pes\View\Template\PhpTemplate;
use Pes\View\Renderer\PhpTemplateRenderer;

// view
use Pes\View\View;
use Pes\View\CompositeView;

// view factory
use \Pes\View\ViewFactory;

// service
use Red\Service\ItemApi\ItemApiService;
use Red\Service\CascadeLoader\CascadeLoaderFactory;
use Red\Service\Menu\DriverService;
use Red\Service\Menu\MenuItemLocationServiceInterface;
use Red\Service\StaticRegistry\StaticRegistryTemplateListClient;
use Red\Service\StaticRegistry\StaticRegistryTemplateListClientInterface;
use Red\Service\StaticRegistry\StaticRegistryListClient;
use Red\Service\StaticRegistry\StaticRegistryListClientInterface;

// Access
use Access\AccessPresentation;
use Access\AccessPresentationInterface;
use Access\Enum\AccessPresentationEnum;

//component
use Component\View\ComponentInterface;

use Red\Component\View\Menu\MenuComponentAbstract;
use Red\Component\View\Menu\MenuComponentInterface;
use Red\Component\View\Menu\LevelComponent;
use Red\Component\View\Menu\ItemComponent;
use Red\Component\View\Menu\ItemComponentInterface;
use Red\Component\View\Menu\DriverComponent;
use Red\Component\View\Menu\DriverComponentInterface;
use Red\Component\View\Menu\DriverButtonsComponent;

use Red\Component\View\Menu\MenuComponentRed;
use Red\Component\View\Menu\MenuComponentSupervisor;
use Red\Component\View\Menu\MenuComponentEventsAdmin;
use Red\Component\View\Menu\MenuComponentRoleGrantor;
use Red\Component\View\Menu\MenuComponentEventsRepresentative;
use Red\Component\View\Menu\MenuComponentEventsVisitor;
use Red\Component\View\Menu\MenuComponentRedAdmin;

use Red\Component\View\Manage\EditMenuSwitchComponent;

use Red\Component\View\Manage\ButtonsMenuComponent;

use Red\Component\View\Manage\ButtonsMenuItemManipulationComponent;
use Red\Component\View\Manage\ButtonsMenuAddComponent;
use Red\Component\View\Manage\ButtonsMenuCutCopyComponent;
use Red\Component\View\Manage\ButtonsMenuDeleteComponent;

use Red\Component\Renderer\Html\Manage\ButtonsItemManipulationRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuAddRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuAddOnelevelRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuPasteOnelevelRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuPasteRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuCutCopyRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuCutCopyEscapeRenderer;
use Red\Component\Renderer\Html\Manage\ButtonsMenuDeleteRenderer;

use Red\Component\View\Manage\EditorActionComponent;

use Red\Component\View\Content\TypeSelect\ItemTypeSelectComponent;
use Red\Component\View\Content\Authored\Paper\PaperComponent;
use Red\Component\View\Content\Authored\Article\ArticleComponent;
use Red\Component\View\Content\Authored\Multipage\MultipageComponent;
use Red\Component\View\Content\Authored\TemplatedComponent;
use Red\Component\View\Content\Authored\Paper\PaperTemplatePreviewComponent;
use Red\Component\View\Content\Authored\Multipage\MultipageTemplatePreviewComponent;
use Red\Component\View\Content\Authored\PaperTemplate\PaperTemplateComponent;

use Red\Component\View\Manage\SelectTemplateComponent;

use Component\View\ElementComponent;
use Component\View\ElementInheritViewModelComponent;

use Red\Component\View\Generated\LanguageSelectComponent;
use Red\Component\View\Generated\SearchPhraseComponent;
use Red\Component\View\Generated\SearchResultComponent;

use Red\Component\View\Manage\EditContentSwitchComponent;

// viewModel
use Component\ViewModel\StatusViewModel;  // jen jméno pro službu delegáta - StatusViewModel definován v app kontejneru
use Red\Component\ViewModel\Menu\Enum\ItemTypeEnum;  // enum pro typ položek menu
use Red\Component\ViewModel\Menu\MenuViewModel;
use Red\Component\ViewModel\Menu\LevelViewModel;
use Red\Component\ViewModel\Menu\ItemViewModel;
use Red\Component\ViewModel\Menu\DriverViewModel;

use Red\Component\ViewModel\Manage\EditorActionViewModel;

use Web\Component\ViewModel\Flash\FlashViewModel;

use Red\Component\ViewModel\Content\Authored\Paper\PaperViewModel;
use Red\Component\ViewModel\Content\Authored\Article\ArticleViewModel;
use Red\Component\ViewModel\Content\Authored\Multipage\MultipageViewModel;
use Red\Component\ViewModel\Content\Authored\Paper\PaperTemplatePreviewViewModel;
use Red\Component\ViewModel\Content\Authored\Multipage\MultipageTemplatePreviewViewModel;
use Red\Component\ViewModel\Content\TypeSelect\ItemTypeSelectViewModel;

use Red\Component\ViewModel\Manage\EditMenuSwitchViewModel;

use Red\Component\ViewModel\Generated\LanguageSelectViewModel;
use Red\Component\ViewModel\Generated\SearchResultViewModel;

// renderery - pro volání služeb renderer kontejneru renderer::class
use Red\Component\Renderer\Html\Menu\MenuRenderer;

use Red\Component\Renderer\Html\Menu\ItemRenderer;
use Red\Component\Renderer\Html\Menu\DriverRenderer;
use Red\Component\Renderer\Html\Menu\DriverRendererEditable;

use Red\Component\Renderer\Html\Content\Authored\Paper\PaperRenderer;
use Red\Component\Renderer\Html\Content\Authored\Paper\HeadlineRenderer;
use Red\Component\Renderer\Html\Content\Authored\Paper\PerexRenderer;
use Red\Component\Renderer\Html\Content\Authored\Paper\SectionsRenderer;
use Red\Component\Renderer\Html\Content\Authored\Paper\PaperRendererEditable;
use Red\Component\Renderer\Html\Content\Authored\Paper\HeadlineRendererEditable;
use Red\Component\Renderer\Html\Content\Authored\Paper\PerexRendererEditable;
use Red\Component\Renderer\Html\Content\Authored\Paper\SectionsRendererEditable;
use Red\Component\Renderer\Html\Content\Authored\Paper\SectionsRendererEditablePreview;
use Red\Component\Renderer\Html\Content\Authored\Article\ArticleRenderer;
use Red\Component\Renderer\Html\Content\Authored\Article\ArticleRendererEditable;

use Red\Component\Renderer\Html\Content\Authored\Multipage\MultipageRenderer;
use Red\Component\Renderer\Html\Content\Authored\Multipage\MultipageRendererEditable;

use Red\Component\Renderer\Html\Manage\EditContentSwitchRenderer;
use Red\Component\Renderer\Html\Manage\SelectTemplateRenderer;

use Red\Component\Renderer\Html\Generated\LanguageSelectRenderer;
use Red\Component\Renderer\Html\Generated\SearchPhraseRenderer;
use Red\Component\Renderer\Html\Generated\SearchResultRenderer;

use Red\Component\Renderer\Html\Content\TypeSelect\ItemTypeSelectRenderer;
use Red\Component\Renderer\Html\Content\TypeSelect\ItemTypeSelectExtendedRenderer;
use Component\Renderer\Html\NoContentForStatusRenderer;
use Component\Renderer\Html\NoPermittedContentRenderer;

// repo
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusFlashRepo;
use Red\Model\Repository\LanguageRepo;
use Red\Model\Repository\HierarchyJoinMenuItemRepo;
use Red\Model\Repository\MenuItemRepo;
use Red\Model\Repository\MenuItemApiRepo;
use Red\Model\Repository\MenuRootRepo;
use Red\Model\Repository\ItemActionRepo;
use Red\Model\Repository\StaticItemRepo;
use Red\Model\Repository\PaperRepo;
use Red\Model\Repository\PaperAggregateSectionsRepo;
use Red\Model\Repository\ArticleRepo;
use Red\Model\Repository\BlockRepo;
use Red\Model\Repository\BlockAggregateRepo;
use Red\Model\Repository\MultipageRepo;

// DAO (pro volání služeb)
use Red\Model\Dao\Hierarchy\HierarchyDao;

// template service
use Template\Seeker\TemplateSeeker;
use Template\Compiler\TemplateCompiler;

// Replace
use Replace\Replace;

// login aggregate ze session - přihlášený uživatel
use Auth\Model\Entity\LoginAggregateFullInterface; // pro app kontejner

// database
use Pes\Database\Handler\Account;
use Pes\Database\Handler\AccountInterface;

/**
 *
 *
 * @author pes2704
 */
class RedGetContainerConfigurator extends ContainerConfiguratorAbstract {

    public function getParams(): iterable {
        return array_merge(
                ConfigurationCache::web(),
                ConfigurationCache::webComponent(),
                ConfigurationCache::menu(),
                ConfigurationCache::redTemplates(),
                ConfigurationCache::staticRegistry(),
                );
    }

    public function getAliases(): iterable {
        return [
            AccountInterface::class => Account::class,
            'presentationAction' => EditorActionComponent::class,
            'languageSelect' => LanguageSelectComponent::class,
            'searchPhrase' => SearchPhraseComponent::class,
        ];
    }

    public function getFactoriesDefinitions(): iterable {
        return [
        ####
        # view
        #
            View::class => function(ContainerInterface $c) {
                return (new View())->setRendererContainer($c->get('rendererContainer'));
            },
            CompositeView::class => function(ContainerInterface $c) {
                return (new CompositeView())->setRendererContainer($c->get('rendererContainer'));
            },                    
            CascadeLoaderFactory::class => function(ContainerInterface $c) {
                return new CascadeLoaderFactory($c->get(ViewFactory::class));
            },
                    
        // components

        ####
        # Komponenty
        #
        # - komponenty je nutné definovat jako factory v getFactoriesDefinitions(), mohou se vyskytovat opakovaně na jedné stránce
        # - view modely pro komponenty jsou definovány jako služby v getServicesDefinitions(), všechny komponenty jednoho typu používají jeden společný model, výjimkou je MenuViewModel
        #
        ####

        ####
        # MenuComponent, LevelComponent, NodeComponent, ItemComponent
        # - stavové objekty, je třeba více kusů
        #
            MenuComponentRed::class => function(ContainerInterface $c) {
                $component = new MenuComponentRed($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);                
                $component->setRendererContainer($c->get('rendererContainer'));
                // VYPNUTO - tlačítko editace menu
//                    $status = $c->get(StatusViewModel::class);
//                    if ($status->presentEditableContent() AND $accessPresentation->isAllowed(EditMenuSwitchComponent::class, AccessPresentationEnum::EDIT)) {
//                    $component->appendComponentView($c->get(EditMenuSwitchComponent::class), MenuComponentInterface::TOGGLE_EDIT_MENU_BUTTON);
//                }
                return $component;
            },
                    
            MenuComponentSupervisor::class => function(ContainerInterface $c) {
                $component = new MenuComponentSupervisor($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);                
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            MenuComponentEventsAdmin::class => function(ContainerInterface $c) {
                $component = new MenuComponentEventsAdmin($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);                
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            MenuComponentRoleGrantor::class => function(ContainerInterface $c) {
                $component = new MenuComponentRoleGrantor($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            MenuComponentEventsRepresentative::class => function(ContainerInterface $c) {
                $component = new MenuComponentEventsRepresentative($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);                
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            MenuComponentEventsVisitor::class => function(ContainerInterface $c) {
                $component = new MenuComponentEventsVisitor($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);                
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            MenuComponentRedAdmin::class => function(ContainerInterface $c) {
                $component = new MenuComponentRedAdmin($c->get(ComponentConfiguration::class), $c);  // kontejner
                $component->setRendererName(MenuRenderer::class);                
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
                    
            LevelComponent::class => function(ContainerInterface $c) {
                $component = new LevelComponent($c->get(ComponentConfiguration::class));
                $component->setData($c->get(LevelViewModel::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            ItemComponent::class => function(ContainerInterface $c) {
                $component = new ItemComponent($c->get(ComponentConfiguration::class));
                $viewModel = $c->get(ItemViewModel::class);
                $component->setData($viewModel);
                $component->setRendererName(ItemRenderer::class);
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            DriverComponent::class => function(ContainerInterface $c) {
                $component = new DriverComponent($c->get(ComponentConfiguration::class));
                /** @var DriverViewModel $viewModel */
                $viewModel = $c->get(DriverViewModel::class);
                $component->setData($viewModel);
                $component->setRendererContainer($c->get('rendererContainer'));   
                return $component;
            },
            DriverButtonsComponent::class => function(ContainerInterface $c) {
                return new DriverButtonsComponent($c->get(ComponentConfiguration::class));
            },
        ####
        # MenuViewModel
        # - stavový objekt, je třeba více kusů
        #
            MenuViewModel::class => function(ContainerInterface $c) {
                return new MenuViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(HierarchyJoinMenuItemRepo::class),
                            $c->get(MenuRootRepo::class),
                            $c->get(ItemApiService::class)
                        );
            },
            LevelViewModel::class => function(ContainerInterface $c) {
                return new LevelViewModel();
            },
            ItemViewModel::class => function(ContainerInterface $c) {
                return new ItemViewModel();
            },
            DriverViewModel::class => function(ContainerInterface $c) {
                return new DriverViewModel($c->get(StatusViewModel::class), $c->get(ItemApiService::class));
            },
            ItemTypeEnum::class => function(ContainerInterface $c) {
                return new ItemTypeEnum();
            },
          
        ####
        # jednotlivé menu komponenty
        # (jsou jen jedna na stránku, pro přehlednost jsou zde)
        #
//                    'menuEventsAdmin'=>
            'menuRedirect' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuRedirect'];
                /** @var MenuComponentRed $component */
                $component = $c->get(MenuComponentRed::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentRed::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            'menuHorizontal' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuHorizontal'];
                /** @var MenuComponentRed $component */
                $component = $c->get(MenuComponentRed::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentRed::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            'menuVertical' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuVertical'];
                /** @var MenuComponentRed $component */
                $component = $c->get(MenuComponentRed::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentRed::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    
//                    $viewModel->setMaxDepth(2);

                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            'menuSupervisor' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuSupervisor'];
                /** @var MenuComponentSupervisor $component */
                $component = $c->get(MenuComponentSupervisor::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                $status = $c->get(StatusViewModel::class);
                // zobrazuje se je v editačním režimu
                if($status->presentEditableContent() AND $accessPresentation->isAllowed(MenuComponentSupervisor::class, AccessPresentationEnum::EDIT)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    
//                    $viewModel->setMaxDepth(2);

                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            'menuEventsAdmin' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuEventsAdmin'];
                /** @var MenuComponentEventsAdmin $component */
                $component = $c->get(MenuComponentEventsAdmin::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentEventsAdmin::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            // A9 (docs/vp/zadani/A9.md): menu správy účtů a rolí. Kořen menu zakládá správce ručně v redakčním systému;
            // dokud kořen neexistuje (nebo site menu nemá v konfiguraci), komponenta nic nezobrazí.
            'menuRoleGrantor' => function(ContainerInterface $c) {
                /** @var MenuComponentRoleGrantor $component */
                $component = $c->get(MenuComponentRoleGrantor::class);
                $menuConfig = $c->get('menu.services')['menuRoleGrantor'] ?? null;
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if (isset($menuConfig)
                        && $accessPresentation->isAllowed(MenuComponentRoleGrantor::class, AccessPresentationEnum::DISPLAY)
                        && $c->get(MenuRootRepo::class)->get($menuConfig['rootName']) !== null) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            'menuEventsRepresentative' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuEventsRepresentative'];
                /** @var MenuComponentEventsRepresentative $component */
                $component = $c->get(MenuComponentEventsRepresentative::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentEventsRepresentative::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },                    
            'menuEventsVisitor' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuEventsVisitor'];
                /** @var MenuComponentEventsVisitor $component */
                $component = $c->get(MenuComponentEventsVisitor::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentEventsVisitor::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    
//                    $viewModel->setMaxDepth(2);

                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            'menuRedAdmin' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuRedAdmin'];
                /** @var MenuComponentRedAdmin $component */
                $component = $c->get(MenuComponentRedAdmin::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MenuComponentRedAdmin::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },                    
            //bloky
            'menuBlocks' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuBlocks'];
                /** @var MenuComponentRed $component */
                $component = $c->get(MenuComponentRed::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                $status = $c->get(StatusViewModel::class);
                // zobrazuje se je v editačním režimu
                if($status->presentEditableContent() AND $accessPresentation->isAllowed(MenuComponentRed::class, AccessPresentationEnum::EDIT)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            //kos
            'menuTrash' => function(ContainerInterface $c) {
                $menuConfig = $c->get('menu.services')['menuTrash'];
                /** @var MenuComponentRed $component */
                $component = $c->get(MenuComponentRed::class);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                $status = $c->get(StatusViewModel::class);
                // zobrazuje se je v editačním režimu
                if($status->presentEditableContent() AND $accessPresentation->isAllowed(MenuComponentRed::class, AccessPresentationEnum::EDIT)) {
                    $component->setItemType($menuConfig['itemtype']);
                    $component->setRenderersNames($menuConfig['levelRenderer'], $menuConfig['levelRendererEditable']);
                    /** @var MenuViewModel $viewModel */
                    $viewModel = $c->get(MenuViewModel::class);
                    $viewModel->setMenuRootName($menuConfig['rootName']);
                    $component->setData($viewModel);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },

            EditMenuSwitchComponent::class => function(ContainerInterface $c) {
                $component = new EditMenuSwitchComponent($configuration);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                $configuration = $c->get(ComponentConfiguration::class);
                if($accessPresentation->isAllowed(EditMenuSwitchComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setData($c->get(EditMenuSwitchViewModel::class));
                    $component->setTemplate(new PhpTemplate($configuration->getTemplate('controleditmenu')));
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            DriverButtonsComponent::class => function(ContainerInterface $c) {
                return new DriverButtonsComponent($c->get(ComponentConfiguration::class));
            },
                ButtonsMenuItemManipulationComponent::class => function(ContainerInterface $c) {
                    $component = new ButtonsMenuComponent($c->get(ComponentConfiguration::class));
                    /** @var AccessPresentationInterface $accessPresentation */
                    $accessPresentation = $c->get(AccessPresentation::class);
                    if($accessPresentation->isAllowed(ButtonsMenuComponent::class, AccessPresentationEnum::EDIT)) {
                        $component->setRendererName(ButtonsItemManipulationRenderer::class);
                    } else {
                        $component->setRendererName(NoPermittedContentRenderer::class);
                    }
                    $component->setRendererContainer($c->get('rendererContainer'));
                    return $component;
                },
                ButtonsMenuDeleteComponent::class => function(ContainerInterface $c) {
                    $component = new ButtonsMenuComponent($c->get(ComponentConfiguration::class)); 
                    /** @var AccessPresentationInterface $accessPresentation */
                    $accessPresentation = $c->get(AccessPresentation::class);
                    if($accessPresentation->isAllowed(ButtonsMenuComponent::class, AccessPresentationEnum::EDIT)) {
                        $component->setRendererName(ButtonsMenuDeleteRenderer::class);
                    } else {
                        $component->setRendererName(NoPermittedContentRenderer::class);
                    }
                    $component->setRendererContainer($c->get('rendererContainer'));
                    return $component;
                },
                ButtonsMenuCutCopyComponent::class => function(ContainerInterface $c) {
                    $component = new ButtonsMenuComponent($c->get(ComponentConfiguration::class)); 
                    /** @var AccessPresentationInterface $accessPresentation */
                    $accessPresentation = $c->get(AccessPresentation::class);
                    if($accessPresentation->isAllowed(ButtonsMenuComponent::class, AccessPresentationEnum::EDIT)) {
                        $statusViewModel = $c->get(StatusViewModel::class);
                        $cut = $statusViewModel->getFlashPostCommand(HierarchyControler::POST_COMMAND_CUT);
                        $copy = $statusViewModel->getFlashPostCommand(HierarchyControler::POST_COMMAND_COPY);
                        $pasteMode = ($cut OR $copy);
                        if ($pasteMode) {
                            $component->setRendererName(ButtonsMenuCutCopyEscapeRenderer::class);
                        } else {
                            $component->setRendererName(ButtonsMenuCutCopyRenderer::class);
                        }
                    } else {
                        $component->setRendererName(NoPermittedContentRenderer::class);
                    }
                    $component->setRendererContainer($c->get('rendererContainer'));
                    return $component;
                },
                ButtonsMenuAddComponent::class => function(ContainerInterface $c) {
                    $component = new ButtonsMenuComponent($c->get(ComponentConfiguration::class));
                    /** @var AccessPresentationInterface $accessPresentation */
                    $accessPresentation = $c->get(AccessPresentation::class);
                    if($accessPresentation->isAllowed(ButtonsMenuComponent::class, AccessPresentationEnum::EDIT)) {
                        $statusViewModel = $c->get(StatusViewModel::class);
                        $cut = $statusViewModel->getFlashPostCommand(HierarchyControler::POST_COMMAND_CUT);
                        $copy = $statusViewModel->getFlashPostCommand(HierarchyControler::POST_COMMAND_COPY);
                        $pasteMode = ($cut OR $copy);
                        if ($pasteMode) {
                            $component->setRendererName(ButtonsMenuPasteRenderer::class);
                        } else {
                            $component->setRendererName(ButtonsMenuAddRenderer::class);
                        }
                    } else {
                        $component->setRendererName(NoPermittedContentRenderer::class);
                    }
                    $component->setRendererContainer($c->get('rendererContainer'));  
                    return $component;
                },                    
        ####
        # Element komponenty - vždy zobrazeny
        #
            ElementComponent::class => function(ContainerInterface $c) {
                $component = new ElementComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            ElementInheritViewModelComponent::class => function(ContainerInterface $c) {
                $component = new ElementInheritViewModelComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
        ## 
        # layout komponenty
        #
            EditorActionComponent::class => function(ContainerInterface $c) {
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new EditorActionComponent($c->get(ComponentConfiguration::class));
                if($accessPresentation->isAllowed(EditorActionComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setData($c->get(EditorActionViewModel::class));
                    $component->setTemplate(new PhpTemplate($configuration->getTemplate('editoraction')));
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },


        ####
        # authored komponenty
        #
            // komponent (t.j. view) - před renderování beforeRenderingHook() vytvoří a připojí objekt template podle vlastností authored komponentu (Paper, Multipage)
            // data (viewModel) "zdědí" od komponentu, do kterého bude vložen - je typu InheritViewModelInterface
            TemplatedComponent::class => function(ContainerInterface $c) {
                $component = new TemplatedComponent(
                        $c->get(ComponentConfiguration::class),
                        $c->get(TemplateSeeker::class)
                     );
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            EditContentSwitchComponent::class => function(ContainerInterface $c) {
                $component = new EditContentSwitchComponent($c->get(ComponentConfiguration::class));
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(EditContentSwitchComponent::class, AccessPresentationEnum::EDIT)) {
                    $component->setRendererName(EditContentSwitchRenderer::class);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
                    
            // komponenty headline, perex, sections - jsou všechny typu ElementInheritDataComponent, mají různé názvy dané konstantou v třídě komponentu PaperComponent
            PaperComponent::HEADLINE => function(ContainerInterface $c) {
                $component = $c->get(ElementInheritViewModelComponent::class);
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            PaperComponent::PEREX => function(ContainerInterface $c) {
                $component = $c->get(ElementInheritViewModelComponent::class);
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            PaperComponent::SECTIONS => function(ContainerInterface $c) {
                $component = $c->get(ElementInheritViewModelComponent::class);
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },

            PaperComponent::class => function(ContainerInterface $c) {
                $component = new PaperComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer')); 
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(PaperComponent::class, AccessPresentationEnum::DISPLAY)) {
                    // komponent s obsahem
                    /** @var PaperViewModel $viewModel */
                    $viewModel = $c->get(PaperViewModel::class);                    
                    $component->setData($viewModel);
                    /** @var TemplatedComponent $templatedComponent */
                    $templatedComponent = $c->get(TemplatedComponent::class);
                    $templatedComponent->setRendererContainer($c->get('rendererContainer'));
                    $headline = $c->get(PaperComponent::HEADLINE);
                    $perex = $c->get(PaperComponent::PEREX);
                    $sections = $c->get(PaperComponent::SECTIONS);
                    // přidání komponent do paper
                    $component->appendComponentView($templatedComponent, PaperComponent::CONTENT);  // TemplatedComponent dědí data PaperComponent                   
                    $templatedComponent->appendComponentView($headline, PaperComponent::HEADLINE);  // HEADLINE dědí data TemplatedComponent
                    $templatedComponent->appendComponentView($perex, PaperComponent::PEREX);  // PEREX dědí data TemplatedComponent
                    $templatedComponent->appendComponentView($sections, PaperComponent::SECTIONS);  // SECTIONS dědí data TemplatedComponent

                    $status = $c->get(StatusViewModel::class);
                    if ($status->presentEditableContent() AND $accessPresentation->isAllowed(PaperComponent::class, AccessPresentationEnum::EDIT)) {
                        $editContentSwithComponent = $c->get(EditContentSwitchComponent::class); // komponent - view s buttonem zapni/vypni editaci (tužtička)
                        $component->appendComponentView($editContentSwithComponent, PaperComponent::BUTTON_EDIT_CONTENT);  // dědí data PaperComponent
                        if ($viewModel->userPerformItemAction() && !$viewModel->isInTrash()) {   // v této chvíli musí mít komponent nastaveno setMenuItemId() - v kontroleru
                            $component->setRendererName(PaperRendererEditable::class);
                            $headline->setRendererName(HeadlineRendererEditable::class);
                            $perex->setRendererName(PerexRendererEditable::class);
                            $sections->setRendererName(SectionsRendererEditable::class);

                            $selectTemplateComponent = $c->get(SelectTemplateComponent::class);
                            $component->appendComponentView($selectTemplateComponent, PaperComponent::SELECT_TEMPLATE);  // dědí data PaperComponent
                        } else {
                            $component->setRendererName(PaperRenderer::class);
                            $headline->setRendererName(HeadlineRenderer::class);
                            $perex->setRendererName(PerexRenderer::class);
                            $sections->setRendererName(SectionsRendererEditablePreview::class);
                        }
                    } else {
                            $component->setRendererName(PaperRenderer::class);
                            $headline->setRendererName(HeadlineRenderer::class);
                            $perex->setRendererName(PerexRenderer::class);
                            $sections->setRendererName(SectionsRenderer::class);
                    }
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                    $component->setRendererContainer($c->get('rendererContainer'));
                }
                return $component;
            },
            PaperTemplatePreviewComponent::class => function(ContainerInterface $c) {
                $component = new PaperTemplatePreviewComponent($c->get(ComponentConfiguration::class));
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(PaperTemplatePreviewComponent::class, AccessPresentationEnum::EDIT)) {
                    // komponent s obsahem
                    /** @var PaperTemplatePreviewViewModel $viewModel */
                    $viewModel = $c->get(PaperTemplatePreviewViewModel::class);
                    $component->setData($viewModel);
                    $component->setRendererName(PaperRenderer::class);
                    /** @var TemplatedComponent $templatedComponent */
                    $templatedComponent = $c->get(TemplatedComponent::class);
                    // přidání komponent do PaperTemplatePreviewComponent
                    $component->appendComponentView($templatedComponent, PaperComponent::CONTENT);
                    $templatedComponent->appendComponentView($c->get(PaperComponent::HEADLINE), PaperComponent::HEADLINE);
                    $templatedComponent->appendComponentView($c->get(PaperComponent::PEREX), PaperComponent::PEREX);
                    $templatedComponent->appendComponentView($c->get(PaperComponent::SECTIONS), PaperComponent::SECTIONS);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            // náhled šablony pro výběr šablony v tiny
            PaperTemplateComponent::class => function(ContainerInterface $c) {
                $component = new PaperTemplateComponent($c->get(ComponentConfiguration::class));
                $component->setData($c->get(PaperViewModel::class));
                $component->setRendererContainer($c->get('rendererContainer'));

                return $component;
            },
            ArticleComponent::class => function(ContainerInterface $c)   {
                /** @var ComponentConfigurationInterface $configuration */
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new ArticleComponent($configuration);                
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(ArticleComponent::class, AccessPresentationEnum::DISPLAY)) {
                    /** @var ArticleViewModel $viewModel */
                    $viewModel = $c->get(ArticleViewModel::class);
                    $component->setData($viewModel);
                    $status = $c->get(StatusViewModel::class);
                    if ($status->presentEditableContent() AND $accessPresentation->isAllowed(ArticleComponent::class, AccessPresentationEnum::EDIT)) {
                        $component->appendComponentView($c->get(EditContentSwitchComponent::class), ArticleComponent::BUTTON_EDIT_CONTENT);
                        if($viewModel->userPerformItemAction() && !$viewModel->isInTrash()) {
                            $component->setRendererName(ArticleRendererEditable::class);
                            if (!$viewModel->hasContent()) {
                                $component->appendComponentView($c->get(SelectTemplateComponent::class), ArticleComponent::SELECT_TEMPLATE);
                            }
                        } else {
                            $component->setRendererName(ArticleRenderer::class);
                        }
                    } else {
                        $component->setRendererName(ArticleRenderer::class);
                    }
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            MultipageComponent::class => function(ContainerInterface $c) {
                $component = new MultipageComponent(
                        $c->get(ComponentConfiguration::class), 
                        $c->get(ItemApiService::class), 
                        $c->get(CascadeLoaderFactory::class)
                    );                
                $component->setRendererContainer($c->get('rendererContainer'));
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MultipageComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $viewModel = $c->get(MultipageViewModel::class);
                    $component->setData($viewModel);

                    // komponent s obsahem
                    /** @var TemplatedComponent $templatedComponent */
                    $templatedComponent = $c->get(TemplatedComponent::class);
                    // přidání komponent do article
                    $component->appendComponentView($templatedComponent, MultipageComponent::CONTENT);

            // zvolí MultipageRenderer nebo MultipageRendererEditable
                    $status = $c->get(StatusViewModel::class);
                    if ($status->presentEditableContent() AND $accessPresentation->isAllowed(MultipageComponent::class, AccessPresentationEnum::EDIT)) {
                        $component->appendComponentView($c->get(EditContentSwitchComponent::class), MultipageComponent::BUTTON_EDIT_CONTENT);
                        if($viewModel->userPerformItemAction() && !$viewModel->isInTrash()) {
                            $component->setRendererName(MultipageRendererEditable::class);
                            $selectTemplateComponent = $c->get(SelectTemplateComponent::class);
                            $component->appendComponentView($selectTemplateComponent, PaperComponent::SELECT_TEMPLATE);
                        } else {
                            $component->setRendererName(MultipageRenderer::class);
                        }
                    } else {
                        $component->setRendererName(MultipageRenderer::class);
                    }
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            MultipageTemplatePreviewComponent::class => function(ContainerInterface $c) {
                $component = new MultipageTemplatePreviewComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(MultipageTemplatePreviewComponent::class, AccessPresentationEnum::EDIT)) {
                    $viewModel = $c->get(MultipageTemplatePreviewViewModel::class);
                    $component->setData($viewModel);

                    // komponent s obsahem
                    /** @var TemplatedComponent $templatedComponent */
                    $templatedComponent = $c->get(TemplatedComponent::class);
                    // přidání komponent do article
                    $component->appendComponentView($templatedComponent, MultipageComponent::CONTENT);
                    $component->setRendererName(MultipageRenderer::class);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                return $component;
            },
            ####
            # komponenty - pro editační režim authored komponent
            #
            #
            SelectTemplateComponent::class  => function(ContainerInterface $c) {
                /** @var ComponentConfigurationInterface $configuration */
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new SelectTemplateComponent($configuration);                
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(SelectTemplateComponent::class, AccessPresentationEnum::EDIT)) {
                    $component->setRendererName(SelectTemplateRenderer::class);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            PaperTemplateButtonsForm::class => function(ContainerInterface $c) {
                $component = new PaperTemplateButtonsForm();
                $component->setRenderer(new PaperButtonsFormRenderer());
                return $component;
                },

            // generated komponenty
            LanguageSelectComponent::class => function(ContainerInterface $c) {
                $component = new LanguageSelectComponent($c->get(ComponentConfiguration::class));                    
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(LanguageSelectComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setData($c->get(LanguageSelectViewModel::class));
                    $component->setRendererName(LanguageSelectRenderer::class);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            SearchResultComponent::class => function(ContainerInterface $c) {
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(LanguageSelectComponent::class, AccessPresentationEnum::DISPLAY)) {                
                    /** @var ComponentConfigurationInterface $configuration */
                    $component = new SearchResultComponent($c->get(ComponentConfiguration::class));
                    $component->setData($c->get(SearchResultViewModel::class));
                    $component->setRendererContainer($c->get('rendererContainer'));
                    $component->setRendererName(SearchResultRenderer::class);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }                
                return $component;
            },
            SearchPhraseComponent::class => function(ContainerInterface $c) {
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                /** @var ComponentConfigurationInterface $configuration */
                $configuration = $c->get(ComponentConfiguration::class);

                $component = new SearchPhraseComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                $component->setRendererName(SearchPhraseRenderer::class);
                return $component;
            },
            ItemTypeSelectComponent::class => function(ContainerInterface $c) {
                $component = new ItemTypeSelectComponent($c->get(ComponentConfiguration::class));                                                                                                                                                                                                                                                                                                         
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);

                if($accessPresentation->isAllowed(ItemTypeSelectComponent::class, AccessPresentationEnum::EDIT)) {
                    $component->setData($c->get(ItemTypeSelectViewModel::class));
                    $component->setRendererName(ItemTypeSelectRenderer::class);
//                    $component->setRendererName(ItemTypeSelectExtendedRenderer::class);
                } else {
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },

            ButtonsItemManipulationComponent::class => function(ContainerInterface $c) {
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new ButtonsItemManipulationComponent($configuration);
                if(!$component->isAllowedToPresent(AccessPresentationEnum::EDIT)) {     //TODO: ??
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            ButtonsMenuManipulationComponent::class => function(ContainerInterface $c) {
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new ButtonsMenuManipulationComponent($configuration);
                if(!$component->isAllowedToPresent(AccessPresentationEnum::EDIT)) {     //TODO: ??
                    $component = $c->get(ElementComponent::class);
                    $component->setRendererName(NoPermittedContentRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
        ];
    }

    public function getServicesDefinitions(): iterable {
        return [
            // configuration - používá parametry nastavené metodou getParams()
            ComponentConfiguration::class => function(ContainerInterface $c) {
                return new ComponentConfiguration(
                        $c->get('logs.directory'),
                        $c->get('logs.render'),
                        $c->get('logs.type'),
                        $c->get('templates')
                    );
            },

            // front kontrolery
            // #170 (ADR 004): administrace – obsah šablonových stránek red
            \Red\Middleware\Redactor\Controler\AdminPageControler::class => function(ContainerInterface $c) {
                return (new \Red\Middleware\Redactor\Controler\AdminPageControler($c->get(StatusSecurityRepo::class), $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class), $c->get(AccessPresentation::class)))->injectContainer($c);
            },
            ComponentStaticControler::class => function(ContainerInterface $c) {
                return (new ComponentStaticControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class)
                        )
                    )->injectContainer($c);  // inject component kontejner
            },
            ComponentRedControler::class => function(ContainerInterface $c) {
                return (new ComponentRedControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class)
                        )
                    )->injectContainer($c);  // inject component kontejner
            },
            MenuControler::class => function(ContainerInterface $c) {
                return (new MenuControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class),
                        $c->get(MenuItemRepo::class),
                        $c->get(StaticItemRepo::class),
                        $c->get(DriverService::class)
                        )
                    )->injectContainer($c);  // inject component kontejner
            },
            TemplateControlerConfiguration::class => function(ContainerInterface $c) {
                return new TemplateControlerConfiguration(
                        $c->get('templates.defaultExtension'),
                        $c->get('templates.folders'),
                        $c->get('templates.list')
                        );
            },

            TemplateControler::class => function(ContainerInterface $c) {
                $co = new TemplateControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class),
                        $c->get(TemplateSeeker::class),
                        $c->get(TemplateControlerConfiguration::class)
                        );                            
                return $co->injectContainer($c);  // inject component kontejner
            },
            TemplateSeeker::class => function(ContainerInterface $c) {
                return new TemplateSeeker($c->get(TemplateControlerConfiguration::class));
            },
            TemplateCompiler::class => function(ContainerInterface $c) {
                return new TemplateCompiler();
            },
            ItemApiService::class => function(ContainerInterface $c) {
                return new ItemApiService();
            },
            // Klient pro seznam šablon z remote auth/events — injektován do StaticItemViewModel
            StaticRegistryTemplateListClientInterface::class => function(ContainerInterface $c) {
                return new StaticRegistryTemplateListClient();
            },
            StaticRegistryTemplateListClient::class => function(ContainerInterface $c) {
                return $c->get(StaticRegistryTemplateListClientInterface::class);
            },
            // Klient pro seznam záznamů SQLite registry — admin přehled static-registry
            StaticRegistryListClientInterface::class => function(ContainerInterface $c) {
                return new StaticRegistryListClient();
            },
            StaticRegistryListClient::class => function(ContainerInterface $c) {
                return $c->get(StaticRegistryListClientInterface::class);
            },
            DriverService::class => function(ContainerInterface $c) {
                return new DriverService(
                        $c->get(StatusViewModel::class), 
                        $c->get(MenuItemRepo::class), 
                        $c->get(MenuRootRepo::class), 
                        $c->get(HierarchyDao::class), 
                        $c->get('menu.services'),
                        $c
                        );
            },
        ####
        # view factory - je to služba kontejneru
        #
            ViewFactory::class => function(ContainerInterface $c) {
                return (new ViewFactory())->setRendererContainer($c->get('rendererContainer'));
            },
                    
        ####
        #
        #
            Replace::class => function(ContainerInterface $c) {
                return new Replace();
            },

        ####
        # renderer container
        #
            'rendererContainer' => function(ContainerInterface $c) {
                // POZOR - TemplateRendererContainer "má" - (->has() vrací true) - pro každé jméno service, pro které existuje třída!
                // služby RendererContainerConfigurator, které jsou přímo jménem třídy (XxxRender::class) musí být konfigurovány v metodě getServicesOverrideDefinitions()
                return (new RendererContainerConfigurator())->configure(new Container(new TemplateRendererContainer()));
            },

        ####

            EditorActionViewModel::class => function(ContainerInterface $c) {
                return new EditorActionViewModel(
                        $c->get(StatusViewModel::class)
                    );
            },
        ####;
        # view modely pro komponenty
        #
            PaperViewModel::class => function(ContainerInterface $c) {
                return new PaperViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class),
                            $c->get(ItemActionRepo::class),
                            $c->get(MenuItemLocationServiceInterface::class),
                            $c->get(PaperAggregateSectionsRepo::class)
                    );
            },
            ArticleViewModel::class => function(ContainerInterface $c) {
                return new ArticleViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class),
                            $c->get(ItemActionRepo::class),
                            $c->get(MenuItemLocationServiceInterface::class),
                            $c->get(ArticleRepo::class)
                    );
            },
            MultipageViewModel::class => function(ContainerInterface $c) {
                return new MultipageViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class),
                            $c->get(ItemActionRepo::class),
                            $c->get(MenuItemLocationServiceInterface::class),
                            $c->get(MultipageRepo::class),
                            $c->get(HierarchyJoinMenuItemRepo::class)
                    );
            },
            PaperTemplatePreviewViewModel::class => function(ContainerInterface $c) {
                return new PaperTemplatePreviewViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class),
                            $c->get(ItemActionRepo::class),
                            $c->get(MenuItemLocationServiceInterface::class),
                            $c->get(PaperAggregateSectionsRepo::class)
                    );
            },
            MultipageTemplatePreviewViewModel::class => function(ContainerInterface $c) {
                return new MultipageTemplatePreviewViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class),
                            $c->get(ItemActionRepo::class),
                            $c->get(MenuItemLocationServiceInterface::class),
                            $c->get(MultipageRepo::class),
                            $c->get(HierarchyJoinMenuItemRepo::class)
                    );
            },
            LanguageSelectViewModel::class => function(ContainerInterface $c) {
                return new LanguageSelectViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(LanguageRepo::class)
                    );
            },
            SearchResultViewModel::class => function(ContainerInterface $c) {
                return new SearchResultViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class)
                    );
            },
            ItemTypeSelectViewModel::class => function(ContainerInterface $c) {
                return new ItemTypeSelectViewModel(
                            $c->get(StatusViewModel::class),
                            $c->get(MenuItemRepo::class)
                    );
            },

//            ## modely pro komponenty s template
            EditMenuSwitchViewModel::class => function(ContainerInterface $c) {
                return new EditMenuSwitchViewModel(
                            $c->get(StatusSecurityRepo::class),
                            $c->get(StatusPresentationRepo::class),
                            $c->get(StatusFlashRepo::class),
                            $c->get(ItemActionRepo::class)
                    );
            },

            // database account, pod kterým view modely (jejich repository) přistupují do databáte
            Account::class => function(ContainerInterface $c) {
                /* @var $user LoginAggregateFullInterface */
                $user = $c->get(LoginAggregateFullInterface::class);
                if (isset($user)) {
                    $roleFk = $user ? $user->getCredentials()->getRoleFk() : "";
                    switch ($roleFk) {
                        case 'administrator':
                            $account = new Account($c->get('web.db.account.administrator.name'), $c->get('web.db.account.administrator.password'));
                            break;
                        case 'supervisor':
                            $account = new Account($c->get('web.db.account.administrator.name'), $c->get('web.db.account.administrator.password'));
                            break;
                        default:
                            if ($roleFk) {
                                $account = new Account($c->get('web.db.account.authenticated.name'), $c->get('web.db.account.authenticated.password'));
                            } else {
                                $account = new Account($c->get('web.db.account.everyone.name'), $c->get('web.db.account.everyone.password'));
                            }
                            break;
                    }
                } else {
                    $account = new Account($c->get('web.db.account.everyone.name'), $c->get('web.db.account.everyone.password'));
                }
                return $account;
            },
        ];
    }
}

