<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

namespace Site\NajdiSi;

use Pes\Application\SessionServicesConfigurator;

use Red\Component\ViewModel\Menu\Enum\ItemTypeEnum;

use Pes\Logger\FileLogger;

/**
 * Description of Configuration
 *
 * @author pes2704
 */
class ConfigurationWeb extends ConfigurationConstants {

    // local
    const RED_TEMPLATES_COMMON = 'local/site/common/templates/red/';
    const RED_TEMPLATES_SITE = 'local/site/'.self::WEB_SITE.'templates/red/';
    const RED_STATIC = 'local/site/'.self::WEB_SITE.'static/';

    ### kontejner ###
    #

    /**
     * Konfigurace kontejneru - vrací parametry pro AppContainerConfigurator
     * @return array
     */
    public static function app() {
        return [
            #################################
            # Konfigurace adresáře logů
            #
            'app.logs.directory' => 'Logs/App',
            'app.logs.type' => FileLogger::APPEND_TO_LOG,
            #
            #################################

            #################################
            # Konfigurace session loggeru
            #
            SessionServicesConfigurator::SESSION_NAME_SERVICE => 'www_na_session',
            // A10: délka session – 0 / null = beze změny (cookie do zavření prohlížeče, úklid podle php.ini).
            // Den veletrhu (návrh): lifetime 43200 (12 h), gcMaxLifetime 43200, savePath 'Sessions' (složka mimo public, zapisovatelná).
            'app.session.lifetime' => 0,
            'app.session.gcMaxLifetime' => 0,
            'app.session.savePath' => '',
            'app.logs.session.file' => 'Session.log',
            'app.logs.session.type' => FileLogger::REWRITE_LOG,
            #
            ##################################

            ##################################
            # Konfigurace router loggeru
            #
            'app.logs.router.file' => 'Router.log',
            'app.logs.router.type' => FileLogger::APPEND_TO_LOG,
            #
            ##################################

            ##################################
            # Konfigurace selector loggeru
            #
            'app.logs.selector.file' => 'Selector.log',
            'app.logs.selector.type' => FileLogger::APPEND_TO_LOG,
            #
            ##################################
            ##################################
            # Konfigurace noMatchedRouteLogger loggeru
            #
            'app.logs.nomatch.file' => 'NoMatchedRoute.log',
            'app.logs.nomatch.type' => FileLogger::APPEND_TO_LOG,
            #
            ##################################
            #
            ];
    }

    /**
     * Konfigurace kontejneru - vrací parametry pro ComponentContainerConfigurator
     *
     * Konfiguruje logování a šablony pro komponenty, které renderují šablony
     *
     * @return array
     */
    public static function webComponent() {
        return [
            'logs.directory' => 'Logs/Components',
            'logs.render' => 'Render.log',
            'logs.type' => FileLogger::REWRITE_LOG,
            'templates' => [
                
                //gdpr    
                'gdpr' => self::WEB_TEMPLATES_COMMON.'layout/gdpr/gdpr.php',

                // common layout templates
                'flash' => self::WEB_TEMPLATES_COMMON.'layout/info/flashMessages.php',
                'login' => self::WEB_TEMPLATES_COMMON.'layout/status/login.php',
                'logout' => self::WEB_TEMPLATES_COMMON.'layout/status/logout.php',
                'editoraction' => self::WEB_TEMPLATES_COMMON.'layout/status/editorAction.php',
                'representativeaction' => self::WEB_TEMPLATES_COMMON.'layout/status/representationAction.php',
                'statusboard' => self::WEB_TEMPLATES_COMMON.'layout/info/statusBoard.php',

                // site layout templates
                'register' => self::WEB_TEMPLATES_SITE.'layout/status/register-with-exhibitor-representative.php',

                // data templates - common
                'list' => self::WEB_TEMPLATES_COMMON.'data/list.php',
                'list2column' => self::WEB_TEMPLATES_COMMON.'data/list2column.php',
                'fields' => self::WEB_TEMPLATES_COMMON.'data/fields.php',
                'fieldsWithSpecificButton' => self::WEB_TEMPLATES_COMMON.'data/fieldsWithSpecificButton.php',
                'formWithFields' => self::WEB_TEMPLATES_COMMON.'data/formWithFields.php',
                'formWithFields2column' => self::WEB_TEMPLATES_COMMON.'data/formWithFields2column.php',
                'formEnctypeMultipartWithFields' => self::WEB_TEMPLATES_COMMON.'data/formEnctypeMultipartWithFields.php',
                'items' => self::WEB_TEMPLATES_COMMON.'data/items.php',
//                'multiEditable' => self::WEB_TEMPLATES_COMMON.'data/multiEditable.php',
//                'multi' => self::WEB_TEMPLATES_COMMON.'data/multi.php',                
                'checkbox' => self::WEB_TEMPLATES_COMMON.'data/checkbox.php',
                'checked' => self::WEB_TEMPLATES_COMMON.'data/checked.php',

                // data templates - components
                'company' => self::WEB_TEMPLATES_SITE.'events/data/company/company.php',     
                'companyEditable' => self::WEB_TEMPLATES_SITE.'events/data/company/company-editable.php',

                'companyContact' => self::WEB_TEMPLATES_SITE.'events/data/company-contact/contact.php',
                'companyContactEditable' => self::WEB_TEMPLATES_SITE.'events/data/company-contact/contact-editable.php',

                'companyAddress' => self::WEB_TEMPLATES_SITE.'events/data/company-address/address.php',
                'companyAddressEditable' => self::WEB_TEMPLATES_SITE.'events/data/company-address/address-editable.php',  

                'companyInfo' => self::WEB_TEMPLATES_SITE.'events/data/company-info/info.php',
                'companyInfoEditable' => self::WEB_TEMPLATES_SITE.'events/data/company-info/info-editable.php',  
    //            'companyInfoEditable' => self::WEB_TEMPLATES_SITE.'events/data/company-info/info-editable-image.php',  

                'job' => self::WEB_TEMPLATES_SITE.'events/data/job/job.php', 
                'jobEditable' => self::WEB_TEMPLATES_SITE.'events/data/job/job-editable.php', 
                
                'network' => self::WEB_TEMPLATES_SITE.'events/data/network/network.php',
                'networkEditable' => self::WEB_TEMPLATES_SITE.'events/data/network/network-editable.php',
                
                'jobTag' => self::WEB_TEMPLATES_SITE.'events/data/job-tag/tag.php',
                'jobTagEditable' => self::WEB_TEMPLATES_SITE.'events/data/job-tag/tag-editable.php',

                'jobToTag' => self::WEB_TEMPLATES_SITE.'events/data/job-to-tag/job-to-tag.php',
                'jobToTagEditable' => self::WEB_TEMPLATES_SITE.'events/data/job-to-tag/job-to-tag-editable.php',

                'document' => self::WEB_TEMPLATES_SITE.'events/data/document/document.php',
                'documentEditable' => self::WEB_TEMPLATES_SITE.'events/data/document/document-editable.php',  

                'visitorProfile' => self::WEB_TEMPLATES_SITE.'events/data/visitor-profile/visitor-profile.php',  
                'visitorProfileEditable' => self::WEB_TEMPLATES_SITE.'events/data/visitor-profile/visitor-profile-editable.php',
                
                'visitorJobRequest' => self::WEB_TEMPLATES_SITE.'events/data/visitor-job-request/visitor-job-request.php',  
                'visitorJobRequestEditable' => self::WEB_TEMPLATES_SITE.'events/data/visitor-job-request/visitor-job-request-editable.php',
                ////
                'representativeCompanyAddress' => self::WEB_TEMPLATES_SITE.'events/representative-company-address.php',
                
            ],
        ];
    }
    /**
     * Konfigurace - parametry common templates
     * @return array
     */
    public static function commonTemplates() {
        return [
            'templates' => self::WEB_TEMPLATES_COMMON,
        ];
    }
    ### presentation ###
    #

    /**
     * Konfigurace prezentace - vrací parametry pro statusPresentationManager
     *
     * Konfiguruje výchozí jazyk webu.
     *
     * @return array
     */
    public static function presentationStatus() {
        return [
            'default_lang_code' => 'cs',
            'accepted_languages' => ['cs']
        ];
    }

    /**
     * Konfigurace prezentace - vrací parametry pro layoutControler
     * @return array
     */
    public static function layoutControler() {
        return [
           // Language packages tinyMce používají krátké i dlouhé kódy, kód odpovídá jménu souboru např cs.js nebo en_US.js - proto mapování
            // pozn. - popisky šablon pro tiny jsou jen česky (TinyInit.js)
            'tinyLanguage' => [
                    'cs' => 'cs',
//                    'de' => 'de',
//                    'en' => 'en_US'
                ],

            // title
            'title' => "Veletrh práce a vzdělávání",

            // folders
            'linksCommon' => self::WEB_LINKS_COMMON,
            'linksSite' => self::WEB_LINKS_SITE,

            // version - postfix ke jménům souborů typu css, jss pro zablokování cachování ve fázi vývoje
            'version' => '',  //?version='.time(), //
            
            // local templates paths
            // php templates
            'templates.layout' => self::WEB_TEMPLATES_SITE.'layout/layout.php',
            'templates.redScripts' => self::RED_TEMPLATES_COMMON.'layout/head/redScripts.php',
            // js templates
            'templates.navConfig' => self::WEB_TEMPLATES_COMMON.'js/navConfig.js',  //???
            'templates.tinyConfig' => self::RED_TEMPLATES_COMMON.'js/tinyConfig.js',

            // linksEditorJs links
            'urlTinyMCE' => self::WEB_ASSETS.'tinymce\js\tinymce\tinymce.min.js',  // tinymce_6.6.1 minified version
            // full dev not mified version:
//            'urlTinyMCE' => self::WEB_ASSETS.'tinymce_6.6.1_dev\js\tinymce\tinymce.js',
            'urlJqueryTinyMCE' => self::WEB_ASSETS.'tinymce-jquery.min.js',         // pro tinyMce 6.6.1   
            // full dev not mified version:
//            'urlJqueryTinyMCE' => self::WEB_ASSETS.'tinymce-jquery.js',         // pro tinyMce 6.6.1   
//            'urlTinyMCE' => "https://cdn.tiny.cloud/1/no-api-key/tinymce/5/jquery.tinymce.min.js",

            'urlTinyInit' => self::WEB_LINKS_COMMON.'js/tinyInit.js',
            'urlEditScript' => self::WEB_LINKS_COMMON . 'js/edit.js',
            // cascade refactor: editace titulku položky menu (dříve v edit.js)
            'urlTitleScript' => self::WEB_LINKS_COMMON . 'js/menu/title.js',

            // linkEditorCss links
            'urlStylesCss' => self::WEB_LINKS_COMMON."css/old/styles.css",
            'urlSemanticCss' => self::WEB_LINKS_SITE."semantic-ui/semantic.min.css",
            'urlContentTemplatesCss' => self::WEB_LINKS_COMMON."css/templates.css",
            'urlMediaCss' => self::WEB_LINKS_COMMON."css/media.css",
            // home page
            'homePageBlockName' => 'home',  // jméno bloku v tabulce blocks
            'homePageFallbackBlockName' => 'home_fallback',

            'templates.poznamky' => self::WEB_TEMPLATES_COMMON.'layout/info/poznamky.php',
            'templates.loaderElement' => self::WEB_TEMPLATES_COMMON.'layout/cascade/loaderElement.php',
            'templates.unknownContent' => self::WEB_TEMPLATES_COMMON.'layout/error/unknownContent.php',

            // hodnoty RequestCache pro hlavičky requestů odesílaných příkazem fetch v cascade.js
            // viz https://developer.mozilla.org/en-US/docs/Web/API/Request/cache
            'cascade.class' => 'cascade',
            // "reload" – don’t take the result from HTTP-cache (if any), but populate the cache with the response (if the response headers permit this action),
            'cascade.cacheReloadOnNav' => 'reload',
            // "default" – fetch uses standard HTTP-cache rules and headers,
            'cascade.cacheLoadOnce' => 'default',
            'apiaction.class' => 'apiaction',
            // cascade refactor: true = body.js načte menuSwap.js; false = jen cascade bez JS navigace v menu
            'menuSwap.enabled' => true,
            
            // mapování komponent na proměnné kontextu v šablonách
            // contextLayoutMap - mapa komponent načtených pouze jednou při načtení webu a cachovaných - viz parametr 'cascade.cacheLoadOnce'
            // contextServiceMap - mapy komponent, které budou v editačním modu načítány vždy znovu novým requestem - viz parametr 'cascade.cacheReloadOnNav'
            // parametry kontext - service/layout mapy jsou:
            //'contextName' => 'service_name'
            //      'contextName' = jméno proměnné v šabloně (bez znaku $, jméno kontextu abcd odpovídá proměnné v PHP šabloně $abcd), bude současně použit jako část URL (API path)
            //      'service_name' = jméno služby component kontejneru
            // Pro 'contextName' použijte jako bezpečné jméno v camel case notaci začínající písmenem, složené z písmen a číslic. 
            // Toto jméno odpovídá jménu proměnné v PHP šabloně (bez znaku $) a tím je dáno, že smí obsahovat jen písmena a číslice, ale je case-sensitive. 
            // Navíc však bude použito jako část API path (api uri), např. 'red/v1/component/menuVlevo', URL je case-insensitive a může docházet ke kódování znaků.
            
            //  název proměnné v šabloně => [routa => název služby v konteneru (obvykle název třídy komponentu)]
            'contextServiceMap' => [
//                    'info' => ["web/v1/service/info"=>InfoBoardComponent::class],
                ],
            //  název proměnné v šabloně => název služby v kontejneru (obvykle název menu komponentu jako string)
            'contextLayoutMap' => [
//                    'menuSvisle' => 'menuVertical',
                ],
            //  název proměnné v šabloně => název služby v konteneru (obvykle název menu komponentu jako string)
            'contextLayoutEditableMap' => [
//                    'bloky' => 'menuBlocks',
//                    'kos' => 'menuTrash',
                ],
            //  název proměnné v šabloně => hodnota targetId příslušná k menu z položky 'contextMenuMap'
            'contextTargetMap' => [
                    'content'=>['id'=>'menu_target'],  
                ],
            'contextMenuMap' => [
//                    'menuSvisle' => ['service'=>'menuVertical', 'targetContext'=>'content'],
                ],
            'contextMenuEditableMap' => [
//                    'bloky' => ['service'=>'menuBlocks', 'targetId'=>'menutarget_content'],
//                    'kos' => ['service'=>'menuTrash', 'targetId'=>'menutarget_content'],
                ],
            'contextBlocksMap' => [
                'aktuality'=>'a1',
                'paticka'=>'a2',
                'organizatorVeletrhu'=>'a3',
                'razitko'=>'a4',
                'socialniSite'=>'a5',
                'banner'=>'a6',
                'logo'=>'a7',
                ],          
            ];
    }
    public static function menu() {
            // menu
            // konfigurace pro kontejner
            // parametry se použijí v kontejneru: $c->get('menu.services')['identifikátor parametrů']
            // 
            // parametry menu jsou:
            //      'rootName' => jméno kořene menu v db tabulce root_name, podle root name se najde uid kořene v hierarchii položek menu a načte se podstrom položek patřících do menu
            //      'itemtype' => jedna z hodnot ItemTypeEnum - určuje výběr rendereru menu item
            //      'levelRenderer' => jméno rendereru pro renderování "úrovně menu" - rodičovského view, který obaluje jednotlivé item view
            //      'levelRendererEditable' => jméno rendereru pro editační režim
        
        /*
         * V šabloně (layout) se volá komponent. Například (v PHP): Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"red/v1/component/menuSupervisor",])  
         * Zde v konfiguraci je 'menuSupervisor' => [.....]
         * V kontejneru je služba 'menuSupervisor', ta vrací komponent pro zobrazení (resp. načtení prostřednictvím cascade a zobrazení) menuSupervisor v šabloně.
         * ( podle root_name
         * Tato služba kontejneru použije parametry 'menuSupervisor' z konfigurace $c->get('menu.services')['menuSupervisor']
         */
        
        return [
            // konfigurace menu komponent v kontejneru
            'menu.services' => [
                    'menuSupervisor' => [
//            menuSupervisor:
//            - nástroj jak vůbec umět přidávat menu
//            - právo display jen supervisor
//            - rootName - root - nutno přidat do menu root položku root -> ?? přidat do menu_supervisor položku static pro změny menu_root
                        'rootName' => 'root',
                        'itemtype' => ItemTypeEnum::MULTILEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    'menuEventsAdmin' => [
                        'rootName' => 'menu events admin',
                        'itemtype' => ItemTypeEnum::MULTILEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    // A9 (docs/vp/zadani/A9.md): správa účtů a rolí – role *_role_grantor; kořen menu se zakládá ručně
                    'menuRoleGrantor' => [
                        'rootName' => 'menu role grantor',
                        'itemtype' => ItemTypeEnum::MULTILEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    'menuEventsRepresentative' => [
                        'rootName' => 'menu representative',
                        'itemtype' => ItemTypeEnum::ONELEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    'menuEventsVisitor' => [
                        'rootName' => 'menu visitor',
                        'itemtype' => ItemTypeEnum::ONELEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    'menuRedAdmin' => [
                        'rootName' => 'menu red admin',
                        'itemtype' => ItemTypeEnum::MULTILEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    'menuVertical' => [
                        'rootName' => 'menu vertical',
                        'itemtype' => ItemTypeEnum::MULTILEVEL,
                        'levelRenderer' => 'menuVertical.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',
                        'targetId'=>'content',
                        ],
                    'menuBlocks' => [
                        'rootName' => 'blocks',
                        'itemtype' => ItemTypeEnum::ONELEVEL,
                        'levelRenderer' => 'menuBlocks.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',  // pro editable mode menuVertical
                        'targetId'=>'content',
                        ],
                    'menuTrash' => [
                        'rootName' => 'trash',
                        'itemtype' => ItemTypeEnum::TRASH,
                        'levelRenderer' => 'menuTrash.levelRenderer',
                        'levelRendererEditable' => 'menuVertical.levelRenderer.editable',  // pro editable mode menuVertical
                        'targetId'=>'content',
                        ],
                ],

            ];
    }

    /**
     * Konfigurace prezentačního objektu - vrací parametry pro transformator
     * @return array
     */
    public static function transformator() {
        return [
            'replace' => [
                'template substitutions',
                'slots',
                'rs substitutions',
                'rs list urls'
            ],
            'publicDirectory' => self::WEB_LINKS_COMMON,
            'siteDirectory' => self::WEB_LINKS_SITE,
            'filesDirectory' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'files/' : self::WEB_FILES_SITE.'files/',
        ];
    }

    public static function mail() {
        return [
            'mail.logs.directory' => 'Logs/Mail',
            'mail.logs.file' => 'Mail.log',
            // volba sady parametrů z Pes\Mail\ParamsTemplates
//            'mail.paramsname' => 'grafiaInterni', 
//            'mail.paramsname' => 'najdisi', // funkční na hostingu
//            'mail.paramsname' => 'najdisiWebSMTP',
//            'mail.paramsname' => 'itGrafiaGmail', 
            'mail.paramsname' => 'smtp4dev', 
            'mail.attachments' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'attachments/' : self::WEB_FILES_SITE.'attachments/',
            'filesDirectory' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'sendmail/' : self::WEB_FILES_SITE.'sendmail/',
            // odesílatelé, pevní příjemci a loga e-mailů — Mail\MailSettings (Z3); chybějící klíč = výchozí hodnota v MailSettings
            'mail.from' => [
                'info' => ['info@najdisi.cz', 'web praci.najdisi.cz'],
                'noreply' => ['noreply@najdisi.cz', 'web praci.najdisi.cz'],
                'testmail' => ['info@najdisi.cz', 'web najdisi'],
                // R1: odesílatel e-mailů rezervací škol – produkční adresu doplní Petr
                'rezervace' => PES_RUNNING_ON_PRODUCTION_HOST ? ['rezervace.skoly@mail', 'Rezervace škol – Veletrh práce'] : ['rezervace@najdisi.test', 'vývoj – rezervace škol'],
            ],
            // mimo produkční hosting jdou pevní příjemci na smyšlené adresy (.test) — při vývoji se nesmí poslat nic skutečným lidem
            'mail.recipients' => PES_RUNNING_ON_PRODUCTION_HOST ? [
                'registration.bcc' => [['webmaster@grafia.cz', 'vs']],
                'exhibitorRegistration.to' => [['slukova@grafia.cz', 'Registace zástupce vystavovatele']],
                'exhibitorRegistration.cc' => [['slehoferova@grafia.cz', 'Registace zástupce vystavovatele']],
                'testmail.to' => [['selnerova@grafia.cz', 'selnerovaV'], ['svoboda@grafia.cz', 'testMail']],
                'reservation.notify' => [['rezervace.skoly@mail', 'Rezervace škol']],   // R1: upozornění na rezervace škol – adresy doplní Petr
            ] : [
                'registration.bcc' => [['webmaster@najdisi.test', 'vývoj – kopie registrace']],
                'exhibitorRegistration.to' => [['vystavovatel-to@najdisi.test', 'vývoj – registrace zástupce vystavovatele']],
                'exhibitorRegistration.cc' => [['vystavovatel-cc@najdisi.test', 'vývoj – registrace zástupce vystavovatele']],
                'testmail.to' => [['testmail@najdisi.test', 'vývoj – testMail']],
                'reservation.notify' => [['rezervace@najdisi.test', 'vývoj – rezervace škol']],
            ],

        ];
    }

    public static function files() {
        // hodnoty nejsou cesty (path), nejsou zakončeny lomítkem, 
        return [
            '@download' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'download' : self::WEB_FILES_SITE.'download',
            '@commonimages' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_COMMON.'images' : self::WEB_FILES_COMMON.'images',
            '@commonmovies' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_COMMON.'movies' : self::WEB_FILES_COMMON.'movies',
            '@siteimages' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'images' : self::WEB_FILES_SITE.'images',
            '@sitemovies' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'movies' : self::WEB_FILES_SITE.'movies',
            '@siteupload' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'upload' : self::WEB_FILES_SITE.'upload',

            '@presenter' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE."presenter" : self::WEB_FILES_SITE."presenter",

        ];
    }

    /** Push config pro red modul (odesílání metadat na auth/events). */
    public static function staticRegistry(): array {
        return StaticRegistryConfiguration::pushConfig(rtrim(self::WEB_SITE, '/'));
    }

    /** Receive config pro Events — SQLite v sqlite/events/ (ne v _files). */
    public static function staticRegistryEventsReceive(): array {
        return StaticRegistryConfiguration::receiveConfig(
            rtrim(self::WEB_SITE, '/'),
            'events/',
            'sqlite/events/static_registry.sqlite'
        );
    }

    /** Receive config pro Auth — SQLite v sqlite/auth/ (ne v _files). */
    public static function staticRegistryAuthReceive(): array {
        return StaticRegistryConfiguration::receiveConfig(
            rtrim(self::WEB_SITE, '/'),
            'auth/',
            'sqlite/auth/static_registry.sqlite'
        );
    }

}
