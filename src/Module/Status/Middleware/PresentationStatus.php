<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */
namespace Status\Middleware;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ResponseInterface;

use Pes\Application\Middleware\AppMiddlewareAbstract;
use Pes\Http\Request;
use Pes\Http\Helper\UriInfoInterface;

use Application\WebAppFactory;
use Site\ConfigurationCache;

use Status\Model\Entity\Presentation;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Entity\PresentationInterface;
use Status\Session\SessionUnlockPolicy;

use UnexpectedValueException;

/**
 * Description of Status
 *
 * @author pes2704
 */
class PresentationStatus extends AppMiddlewareAbstract implements MiddlewareInterface {

    private $container;
    private $statusPresentationRepo;
    
    /**
     * {@inheritDoc}
     * 
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     * @return ResponseInterface
     */
    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $container = $this->getApp()->getAppContainer();
        /** @var SessionUnlockPolicy $unlockPolicy */
        $unlockPolicy = $container->get(SessionUnlockPolicy::class);
        /** @var StatusPresentationRepo $statusPresentationRepo */
        $statusPresentationRepo = $container->get(StatusPresentationRepo::class);
        $statusPresentation = $statusPresentationRepo->get();
        if (!isset($statusPresentation)) {
            $statusPresentation = new Presentation();
            $statusPresentationRepo->add($statusPresentation);
        }
        $this->setPresentationLanguage($statusPresentation, $request);
        $previousLastGet = $statusPresentation->getLastGetResourcePath();
        $lastGetRecorded = $this->setLastGetPath($statusPresentation, $request, $unlockPolicy);

        if ($request->getMethod() == 'GET') {
            $statusPresentationRepo->flush();   // uloží lang/lastGet; fragment flag se shodí (entita zůstane v paměti)
        }

        $response = $handler->handle($request);

        // lastGet se uložil předběžně (čte ho i Transform při renderu). Nebyla-li odpověď stránka (soubor, obrázek,
        // JSON, přesměrování, chyba), vrátí se předchozí hodnota – redirectSeeLastGet pak nevede na soubor.
        if ($lastGetRecorded && !$unlockPolicy->isPageResponse($response) && !$statusPresentationRepo->isFinished()) {
            $statusPresentation->setLastGetResourcePath($previousLastGet ?? '/');
        }

        // Po UnlockStatus::reopen() (flash / presenteddriver) zapsat in-memory změny (např. menuItem).
        // U ostatních cascade GET (finish bez reopen) přeskočit — session je closed.
        if (!$statusPresentationRepo->isFinished()) {
            $statusPresentationRepo->flush();
        }

        return $response;
    }

    /**
     * Nastaví jazyk prezentace pokud není nastaven. Pokud je již se statusu entita language, požadovaný jazyk v requestu nehraje roli.
     * 
     * @param ServerRequestInterface $request
     */
    private function setPresentationLanguage(PresentationInterface $statusPresentation, ServerRequestInterface $request) {
        // jazyk prezentace
        if (is_null($statusPresentation->getLanguageCode())) {
            $langCode = $this->getRequestedLangCode($request);
            $statusPresentation->setRequestedLangCode($langCode);
            $statusPresentation->setLanguageCode($langCode);
        }
    }

    /**
     * Pro GET request uloží uri do StatusPresentation (předběžně; po odpovědi viz SessionUnlockPolicy::isPageResponse()).
     * Cascade fragmenty se neukládají — viz SessionUnlockPolicy::shouldRecordLastGet().
     *
     * Poznámka: Použito pro přesměrování redirectLastGet a pro Transform!
     */
    private function setLastGetPath(
        PresentationInterface $statusPresentation,
        ServerRequestInterface $request,
        SessionUnlockPolicy $unlockPolicy
    ): bool {
        if ($unlockPolicy->shouldRecordLastGet($request)) {
            $statusPresentation->setLastGetResourcePath($this->getRestUri($request));
            return true;
        }
        return false;
    }
    
    private function getRestUri(ServerRequestInterface $request) {
        /** @var UriInfoInterface $uriInfo */
        $uriInfo = $request->getAttribute(Request::URI_INFO_ATTRIBUTE_NAME);
        return $uriInfo->getRestUri();    
    }
    
    /**
     * Vrací kód jazyka podle kódu jazyka požadovaného v requestu (z hlavičky Accept-Language), pokud takový jazyk existuje v seznamu akceptovaných jazyků v konfiguraci. 
     * Pokud takový jazyk aplikace není v konfiguraci, pak vrací defaultní hodnotu jazyka aplikace, také uvedenou v konfiguraci.
     *
     * @param ServerRequestInterface $request
     * @return LanguageInterface
     * @throws UnexpectedValueException
     */
    private function getRequestedLangCode(ServerRequestInterface $request) {
        $requestedLangCode = $request->getAttribute(WebAppFactory::REQUESTED_LANGUAGE_ATTRIBUTE_NAME);
        
        if (in_array($requestedLangCode, ConfigurationCache::presentationStatus()['accepted_languages'])) {
            $langCode = $requestedLangCode;
        } else {
//            user_error("Podle hlavičky requestu Accept-Language je požadován kód jazyka $requestedLangCode. "
//                    . "Takový kód jazyka nebyl nalezen mezi jazyky v konfiguraci. Nastaven default jazyk aplikace.", E_USER_NOTICE);
            $langCode = ConfigurationCache::presentationStatus()['default_lang_code'];
        }
        return $langCode;
    }

}