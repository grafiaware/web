<?php

namespace Events\Middleware\Events\Controler;

use Site\ConfigurationCache;
use Mail\MailSettings;
use FrontControler\FrontControlerAbstract;
use Auth\Model\Entity\LoginAggregateFullInterface;

//use Red\Model\Entity\LoginAggregateFullInterface;
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */

use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;

use Events\Model\Repository\VisitorProfileRepo;
use Events\Model\Repository\VisitorProfileRepoInterface;

use Events\Model\Repository\VisitorJobRequestRepo;
use Events\Model\Repository\VisitorJobRequestRepoInterface;

use Events\Model\Repository\DocumentRepo;
use Events\Model\Repository\DocumentRepoInterface;

use Events\Model\Repository\RepresentativeRepoInterface;
//use Events\Model\Repository\RepresentativeRepo;

use Events\Model\Entity\VisitorProfile;
use Events\Model\Entity\VisitorProfileIntertface;
use Events\Model\Entity\Document;
use Events\Model\Entity\DocumentInterface;
use Events\Model\Entity\VisitorJobRequest;
use Events\Model\Entity\VisitorJobRequestInterface;
use Events\Model\Repository\JobRepo;
use Events\Model\Repository\JobRepoInterface;
use Events\Model\Entity\Job;
use Events\Model\Entity\JobInterface;

use Status\Model\Enum\FlashSeverityEnum;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Pes\Http\Helper\RequestStatus;
use Pes\Http\Request\RequestParams;
use Pes\Http\Factory\ResponseFactory;
use Pes\Http\Response;

use Pes\Mail\MailInterface;
use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\Attachment; 
use Pes\Mail\Assembly\StringAttachment;
use Pes\Mail\Assembly\Party;

use Access\Enum\RoleEnum;
use Events\Service\JobRequest\JobRequestDocuments;
use Events\Service\JobRequest\JobRequestMailer;
use Events\Service\Lottery\AuthLookup;



/**
 * 
 */
class VisitorJobRequestControler extends FrontControlerAbstract {

    const UPLOADED_KEY_CV = JobRequestDocuments::UPLOADED_KEY_CV;
    const UPLOADED_KEY_LETTER = JobRequestDocuments::UPLOADED_KEY_LETTER;

//    private $multiple = false;
//    private $accept;

    /**
     * 
     * @var VisitorProfileRepoInterface
     */
    private $visitorProfileRepo;
    /**
     * 
     * @var VisitorJobRequestRepoInterface
     */
    private $visitorJobRequestRepo;
    /**
     * 
     * @var DocumentRepoInterface
     */
    private $documentRepo;
    /**
     * 
     * @var RepresentativeRepoInterface
     */
    private $representativeRepo;
     /**
     * 
     * @var JobRepoInterface
     */
    private $jobRepo;
    
    
    /**
     * 
     * @param StatusSecurityRepo $statusSecurityRepo
     * @param StatusFlashRepo $statusFlashRepo
     * @param StatusPresentationRepo $statusPresentationRepo
     * @param VisitorProfileRepoInterface $visitorProfileRepo
     * @param VisitorJobRequestRepoInterface $visitorJobRequesRepo
     * @param DocumentRepoInterface $documentRepo
     * @param RepresentativeRepoInterface $representativeRepo
     */
    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            
            VisitorProfileRepoInterface $visitorProfileRepo,
            VisitorJobRequestRepoInterface $visitorJobRequesRepo,          
            DocumentRepoInterface $documentRepo,
            RepresentativeRepoInterface $representativeRepo,
            JobRepoInterface $jobRepo,
            private JobRequestDocuments $jobRequestDocuments,
            private JobRequestMailer $jobRequestMailer,
            private AuthLookup $authLookup,
            private ?\Events\Service\Document\JobRequestDocumentService $documents = null   // H2d
            ) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
        $this->visitorProfileRepo = $visitorProfileRepo;
        $this->visitorJobRequestRepo = $visitorJobRequesRepo;        
        $this->documentRepo = $documentRepo;
        $this->representativeRepo = $representativeRepo;
        $this->jobRepo =  $jobRepo;
    }

        
    
    
    
    /**
     * Visitor 'odesílá' data pro zaměstnavatele - vytváří se visitorJobRequest
     *     
     * @param ServerRequestInterface $request
     * @param type $jobId
     * @return type
     */
    public function addRequest(ServerRequestInterface $request, $jobId) {
        $loginAggregateCredentials = $this->statusSecurityRepo->get()->getLoginAggregate();
        if (!isset($loginAggregateCredentials)) {
            return (new ResponseFactory())->createResponse()->withStatus(401);  // Unathorized
        }
        $loginName = $loginAggregateCredentials->getLoginName();
        if ($loginAggregateCredentials->getCredentials()?->getRoleFk() !== RoleEnum::VISITOR) {
            $this->addFlashMessage("Zájem o pozici může odeslat jen přihlášený návštěvník.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        if (!\Access\Consent\ConsentState::mayUsePersonalData($this->statusSecurityRepo->get())) {   // C1
            $this->addFlashMessage("Údaje zaměstnavateli lze odeslat až po udělení souhlasu se zpracováním osobních údajů "
                . "(stránka „Souhlas se zpracováním osobních údajů“).", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        /** @var JobInterface  $job */
        $job = $this->jobRepo->get($jobId);
        if (!isset($job)) {
            $this->addFlashMessage("Pozice nenalezena.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $visitorProfile = $this->visitorProfileRepo->get($loginName);
        if (!isset($visitorProfile)) {
            $this->addFlashMessage("Zájem o pozici může odeslat jen návštěvník s vyplněným profilem.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        if (null !== $this->visitorJobRequestRepo->get($loginName, $jobId)) {
            $this->addFlashMessage("Zájem o tuto pozici byl již odeslán dříve.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }

        $jobRequest = new VisitorJobRequest();
        // loginName a jobId je složený id
        $jobRequest->setLoginLoginName($loginName);
        $jobRequest->setJobId($jobId);
        $this->hydrateJobRequest($request, $jobRequest);
        $visitorEmail = $this->authLookup->emailOf($loginName);
        if (isset($visitorEmail)) {
            $jobRequest->setEmail($visitorEmail);   // e-mail z registrace, ne z formuláře (pole je jen pro čtení)
        }
        if ($this->moreDocuments()) {
            // H2d: kopie dokumentů vybraných z profilu (bez výběru ve formuláři životopis a dopis), vazby až po uložení zájmu
            $documentMessages = [];
            $copies = $this->documents->copyFromProfile($jobRequest, $visitorProfile,
                    $this->selectedDocuments($request, $visitorProfile), $documentMessages);
            $this->visitorJobRequestRepo->add($jobRequest);
            $this->visitorJobRequestRepo->flush();   // zájem musí být v DB před vazbami dokumentů (cizí klíč)
            $this->documents->link($jobRequest, $copies, true);
        } else {
            // #174: dokumenty – nahraný soubor má přednost, jinak kopie z profilu; před add(), zájem se ukládá hned
            $documentMessages = $this->jobRequestDocuments->attach($jobRequest, $visitorProfile,
                    $request->getUploadedFiles() ?? [], (string) $loginAggregateCredentials->getLoginNameHash());
            $this->visitorJobRequestRepo->add($jobRequest);
        }
        $this->recordConsentSent($loginName, (int) $jobId, $job);   // C1 krok 2

        $this->addFlashMessage("Zájem o pozici {$job->getNazev()} odeslán.", FlashSeverityEnum::SUCCESS);
        foreach ($documentMessages as $message) {
            $this->addFlashMessage($message, FlashSeverityEnum::WARNING);
        }
        if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.zajem-email')) {
            $this->notifyJobRequest($jobRequest, $job, $visitorEmail);
        }
        return $this->redirectSeeLastGet($request);
    }

    /**
     * #173: e-mail se zájmem o pozici všem zástupcům firmy (adresa z registrace) a potvrzení návštěvníkovi.
     * Zájem je uložený i při chybě odeslání – zástupce ho vidí v profilu, může si ho poslat znovu (#172).
     */
    private function notifyJobRequest(VisitorJobRequestInterface $jobRequest, JobInterface $job, ?string $visitorEmail): void {
        $mailDocuments = $this->mailDocuments($jobRequest);
        $failed = false;
        foreach ($this->representativeRepo->findByCompany($job->getCompanyId()) as $representative) {
            $representativeLogin = $representative->getLoginLoginName();
            $email = $this->authLookup->emailOf($representativeLogin);
            if (isset($email)) {
                try {
                    $this->jobRequestMailer->sendToRepresentative($jobRequest, $job, $email, $representativeLogin, $mailDocuments);
                } catch (\Throwable $e) {
                    $failed = true;
                }
            }
        }
        if ($failed) {
            $this->addFlashMessage("E-mail zaměstnavateli se nepodařilo odeslat. Zájem je uložen, zaměstnavatel ho uvidí na webu.", FlashSeverityEnum::WARNING);
        }
        if (isset($visitorEmail)) {
            try {
                $this->jobRequestMailer->sendConfirmationToVisitor($jobRequest, $job, $visitorEmail, $mailDocuments);
            } catch (\Throwable $e) {
                $this->addFlashMessage("Potvrzení na váš e-mail se nepodařilo odeslat.", FlashSeverityEnum::WARNING);
            }
        }
    }

    public function updateRequest(ServerRequestInterface $request, $jobId, $loginloginname) {
        $statusSecurity = $this->statusSecurityRepo->get();
        $loginAggregateCredentials = $statusSecurity->getLoginAggregate();
        if (!isset($loginAggregateCredentials)) {
            $response = (new ResponseFactory())->createResponse()->withStatus(401);  // Unathorized
        } else {
            $loginName = $loginAggregateCredentials->getLoginName();         
            /** @var JobInterface  $job */                     
            $job = $this->jobRepo->get($jobId);
            $jobRequest = $this->visitorJobRequestRepo->get($loginName, $jobId);             

            if (!isset($jobRequest)) {
                $this->addFlashMessage("Zájem o tuto pozici byl již odeslán dříve.", FlashSeverityEnum::WARNING);  // error
            } else {
                $this->hydrateJobRequest($request, $jobRequest);
                
//                // z post dat
//                $files = $request->getUploadedFiles();  
//                /** @var UploadedFileInterface $file */
//                if(isset($files) AND $files) {  //pro uploadovane soubory vyrobi documenty z post dat a zaradi do visitorJobRequest
//                        $this->processingDocs($files, $visitorJobRequestData);  
//                }
//                // ve $visitorJobRequestData je id příslušného documentu, byl-li zadan ve formulari
//                                                
//                // pokud neni jiz naplneno z Post dat, documenty z VisitorProfile, pokud existuji, -  pridat "kopie" do visitorJobRequest
//                //$pomcv = $visitorJobRequestData->getCvDocument();                     
//                if (!$visitorJobRequestData->getCvDocument()) {    // neni naplneno z uploadu? - naplnit z profilu                                                                            
//                    if  ($visitorProfileData->getCvDocument() ) {  // cv je v profilu? -ano
//                        /** @var DocumentInterface $cvDocument */
//                        $cvDocument = $this->container->get(Document::class);    // pozn. potřebuju  každý document jiný -getFactoriesDefinitions
//                        $this->documentRepo->add($cvDocument);   
//                        
//                        $cvDocumentIdFromProfile = $visitorProfileData->getCvDocument();
//                        $cvDocumentFromProfile = $this->documentRepo->get($cvDocumentIdFromProfile);                  
//
//                        $cvDocument->setContent($cvDocumentFromProfile->getContent());
//                        $cvDocument->setDocumentFilename($cvDocumentFromProfile->getDocumentFilename());
//                        $cvDocument->setDocumentMimetype($cvDocumentFromProfile->getDocumentMimetype());
//
//                        $visitorJobRequestData->setCvDocument($cvDocument->getId());
//                    }    
//                } 
//                
//                //$pomletter = $visitorJobRequestData->getLetterDocument();
//                if ( !$visitorJobRequestData->getLetterDocument() ) {  // neni naplneno z uploadu? - naplnit z profilu
//                    if ($visitorProfileData->getLetterDocument() ) {
//                        /** @var DocumentInterface $letterDocument */
//                        $letterDocument =  $this->container->get(Document::class);     // pozn. potřebuju  každý document jiný -getFactoriesDefinitions
//                        $this->documentRepo->add($letterDocument);                    
//                        
//                        $letterDocumentIdFromProfile = $visitorProfileData->getLetterDocument();                    
//                        $letterDocumentFromProfile = $this->documentRepo->get($letterDocumentIdFromProfile);     
//
//                        $letterDocument->setContent($letterDocumentFromProfile->getContent());
//                        $letterDocument->setDocumentFilename($letterDocumentFromProfile->getDocumentFilename());
//                        $letterDocument->setDocumentMimetype($letterDocumentFromProfile->getDocumentMimetype());                    
//
//                        $visitorJobRequestData->setLetterDocument($letterDocument->getId());
//                    }
//                }             
                           
                $this->addFlashMessage("Pracovní údaje odeslány pro pozici" . $job->getNazev(). "." );
            }            
            
            return $this->redirectSeeLastGet($request);
        }
    }    
    private function hydrateJobRequest(ServerRequestInterface $request, VisitorJobRequestInterface $jobRequest) {
                $requestParams = new RequestParams();        
                $jobRequest->setPrefix($requestParams->getParsedBodyParam($request, 'prefix'));
                $jobRequest->setName($requestParams->getParsedBodyParam($request, 'name'));
                $jobRequest->setSurname($requestParams->getParsedBodyParam($request, 'surname'));
                $jobRequest->setPostfix($requestParams->getParsedBodyParam($request, 'postfix'));
                $jobRequest->setEmail($requestParams->getParsedBodyParam($request, 'email'));
                $jobRequest->setPhone($requestParams->getParsedBodyParam($request, 'phone'));
                $jobRequest->setCvEducationText($requestParams->getParsedBodyParam($request, 'cv-education-text'));
                $jobRequest->setCvSkillsText($requestParams->getParsedBodyParam($request, 'cv-skills-text'));                                        
    }
    
     /**
     * Representative odesílá mailem sobě.    
     * @param ServerRequestInterface $request
     * @param type $visitorLoginName
     * @param type $jobId
     * @return type
     */
    public function sendJobRequest(ServerRequestInterface $request, $jobId, $visitorLoginName) {   // #172: pořadí podle routy /job/:jobId/jobrequest/:loginloginname/send          
        $isRepresentative = false;
        
        /** @var StatusSecurityRepo $statusSecurityRepo */
        $statusSecurity = $this->statusSecurityRepo->get();
        /** @var LoginAggregateFullInterface $loginAggregateFull */
        $loginAggregateFull = $statusSecurity->getLoginAggregate();                   
        
        if (!isset($loginAggregateFull)) {
            $response = (new ResponseFactory())->createResponse();
            return $response->withStatus(401);  // Unathorized
        } else {
            $namePrihlasenehoRepresentanta = $loginAggregateFull->getLoginName();  //prihlaseny          
            $role = $loginAggregateFull->getCredentials()->getRoleFk() ?? ''; 
            
            if (isset($role) AND ($role==ConfigurationCache::auth()['roleRepresentative'])   ) {                
                /**  @var  Job $job  */
                $job = $this->jobRepo->get($jobId);
                if ( isset($job) AND $this->representativeRepo->get($namePrihlasenehoRepresentanta, $job->getCompanyId()) )  {                                          
                    $isRepresentative = true;                                           
                    $mailPrihlasenehoRepresentanta = $loginAggregateFull->getRegistration()->getEmail();            
                }    
            }                         
                        
            if ($isRepresentative && !$this->visitorDataVisible((string) $visitorLoginName)) {   // C1: odvolaný souhlas – lhůta před smazáním
                $this->addFlashMessage("Návštěvník odvolal souhlas se zpracováním údajů – údaje nelze odeslat.", FlashSeverityEnum::WARNING);
                return $this->redirectSeeLastGet($request);
            }
            if ($isRepresentative) {        
                /** @var VisitorJobRequestInterface  $visitorJobRequest */
                $visitorJobRequest = $this->visitorJobRequestRepo->get($visitorLoginName, $jobId);
                /** @var JobInterface  $job */                     
                $job = $this->jobRepo->get($jobId);
                if (!isset($visitorJobRequest)) {
                    $this->addFlashMessage("Pracovní údaje návštěvníka " . $visitorLoginName . "  nenalezeny v databázi.");
                } else {                                                                                   
                    //$this->addFlashMessage("Budu mailem odesílat.");  
                    try {
                        $this->jobRequestMailer->sendToRepresentative($visitorJobRequest, $job,
                                $mailPrihlasenehoRepresentanta, $namePrihlasenehoRepresentanta, $this->mailDocuments($visitorJobRequest));
                    } catch (\Throwable $e) {
                        $this->addFlashMessage("E-mail se nepodařilo odeslat.", FlashSeverityEnum::WARNING);
                        return $this->redirectSeeLastGet($request);
                    }
                    $this->addFlashMessage("Pracovní údaje pro pozici " .  $job->getNazev() . " odeslány.");
                }                                                                                                                           
                
            } else {
                $this->addFlashMessage("Pracovní údaje smí mailem odesílat pouze vystavovatel.");
            }        
        
        }        
                                        
        return $this->redirectSeeLastGet($request);
    }

    /**
     * H2d: POST events/v1/job/:jobId/jobrequest/:loginname/document – přiložit k uloženému zájmu další dokumenty
     * z profilu (pole documents[]). Firmě se pošlou až tlačítkem „Odeslat doplněné dokumenty“.
     */
    public function addDocuments(ServerRequestInterface $request, $jobId, $loginname) {
        $jobRequest = $this->ownJobRequest($request, $jobId, (string) $loginname);
        if (!$jobRequest instanceof VisitorJobRequestInterface) {
            return $jobRequest;
        }
        $profile = $this->visitorProfileRepo->get((string) $loginname);
        $ids = (new RequestParams())->getParsedBodyParam($request, 'documents');
        if (!isset($profile) || !is_array($ids) || !$ids) {
            $this->addFlashMessage("Nevybrali jste žádný dokument.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $before = count($this->documents->unsent($jobRequest));
        foreach ($this->documents->attachFromProfile($jobRequest, $profile, $ids, false) as $message) {
            $this->addFlashMessage($message, FlashSeverityEnum::WARNING);
        }
        $added = count($this->documents->unsent($jobRequest)) - $before;
        if ($added > 0) {
            $this->addFlashMessage("Přiloženo dokumentů: $added. Zaměstnavateli je pošlete tlačítkem „Odeslat doplněné dokumenty firmě“.",
                    FlashSeverityEnum::SUCCESS);
        }
        return $this->redirectSeeLastGet($request);
    }

    /** H2d: POST events/v1/job/:jobId/jobrequest/:loginname/document/:documentId/remove – jen doplněný neodeslaný dokument. */
    public function removeDocument(ServerRequestInterface $request, $jobId, $loginname, $documentId) {
        $jobRequest = $this->ownJobRequest($request, $jobId, (string) $loginname, false);
        if (!$jobRequest instanceof VisitorJobRequestInterface) {
            return $jobRequest;
        }
        if ($this->documents->removeUnsent($jobRequest, (int) $documentId)) {
            $this->addFlashMessage("Dokument odebrán ze zájmu o pozici.", FlashSeverityEnum::SUCCESS);
        } else {
            $this->addFlashMessage("Odeslaný dokument už odebrat nelze – zaměstnavatel ho má.", FlashSeverityEnum::WARNING);
        }
        return $this->redirectSeeLastGet($request);
    }

    /**
     * H2d: POST events/v1/job/:jobId/jobrequest/:loginname/document/send – doplněné dokumenty firmě. Dokumenty se označí
     * jako předané (zástupce je hned vidí na webu) a jdou e-mailem všem zástupcům firmy; potvrzení návštěvníkovi.
     */
    public function sendDocuments(ServerRequestInterface $request, $jobId, $loginname) {
        $jobRequest = $this->ownJobRequest($request, $jobId, (string) $loginname);
        if (!$jobRequest instanceof VisitorJobRequestInterface) {
            return $jobRequest;
        }
        $job = $this->jobRepo->get($jobId);
        $unsent = $this->documents->unsent($jobRequest);
        if (!isset($job) || !$unsent) {
            $this->addFlashMessage("Žádné doplněné dokumenty k odeslání.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $mailDocuments = $this->documents->documentsForMail($unsent);
        $this->documents->markSent($jobRequest, array_map(fn($row) => (int) $row['id'], $unsent));
        $this->recordConsentSent((string) $loginname, (int) $jobId, $job);   // C1 krok 2 – další předání údajů firmě
        $failed = false;
        foreach ($this->representativeRepo->findByCompany($job->getCompanyId()) as $representative) {
            $representativeLogin = $representative->getLoginLoginName();
            $email = $this->authLookup->emailOf($representativeLogin);
            if (isset($email)) {
                try {
                    $this->jobRequestMailer->sendAddedDocuments($jobRequest, $job, $email, $representativeLogin, $mailDocuments);
                } catch (\Throwable $e) {
                    $failed = true;
                }
            }
        }
        $this->addFlashMessage("Doplněné dokumenty odeslány zaměstnavateli (" . count($unsent) . ").", FlashSeverityEnum::SUCCESS);
        if ($failed) {
            $this->addFlashMessage("E-mail zaměstnavateli se nepodařilo odeslat. Dokumenty uvidí u zájmu na webu.", FlashSeverityEnum::WARNING);
        }
        $visitorEmail = $this->authLookup->emailOf((string) $loginname);
        if (isset($visitorEmail)) {
            try {
                $this->jobRequestMailer->sendAddedConfirmationToVisitor($jobRequest, $job, $visitorEmail, $mailDocuments);
            } catch (\Throwable $e) {
                $this->addFlashMessage("Potvrzení na váš e-mail se nepodařilo odeslat.", FlashSeverityEnum::WARNING);
            }
        }
        return $this->redirectSeeLastGet($request);
    }

    /**
     * H2d: zájem přihlášeného návštěvníka (autora), jinak odpověď. $needConsent: přiložení a odeslání vyžaduje souhlas (C1).
     */
    private function ownJobRequest(ServerRequestInterface $request, $jobId, string $loginname, bool $needConsent = true) {
        $loginAggregate = $this->statusSecurityRepo->get()->getLoginAggregate();
        if (!isset($loginAggregate)) {
            return (new ResponseFactory())->createResponse()->withStatus(401);
        }
        if ($loginAggregate->getCredentials()?->getRoleFk() !== RoleEnum::VISITOR || $loginAggregate->getLoginName() !== $loginname) {
            $this->addFlashMessage("Dokumenty k zájmu o pozici může přikládat jen jeho autor.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        if ($needConsent && !\Access\Consent\ConsentState::mayUsePersonalData($this->statusSecurityRepo->get())) {
            $this->addFlashMessage("Údaje zaměstnavateli lze odeslat až po udělení souhlasu se zpracováním osobních údajů "
                . "(stránka „Souhlas se zpracováním osobních údajů“).", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $jobRequest = $this->visitorJobRequestRepo->get($loginname, $jobId);
        if (!isset($jobRequest)) {
            $this->addFlashMessage("Zájem o pozici nenalezen.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        return $jobRequest;
    }

    /** H2d: dokumenty vybrané ve formuláři zájmu; formulář bez výběru (documents-form chybí) = životopis a dopis. @return int[] */
    private function selectedDocuments(ServerRequestInterface $request, $visitorProfile): array {
        $params = new RequestParams();
        if ($params->getParsedBodyParam($request, 'documents-form') === null) {
            return $this->documents->defaultSelection($visitorProfile);
        }
        $ids = $params->getParsedBodyParam($request, 'documents');
        return is_array($ids) ? array_map('intval', $ids) : [];
    }

    /** H2d: přílohy e-mailu z vazeb (předané firmě); vypnutý přepínač = null (životopis a dopis ze sloupců). */
    private function mailDocuments(VisitorJobRequestInterface $jobRequest): ?array {
        if (!$this->moreDocuments()) {
            return null;
        }
        return $this->documents->documentsForMail($this->documents->list($jobRequest, true));
    }

    private function moreDocuments(): bool {
        return isset($this->documents) && \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.zajem-dokumenty');
    }

    /** C1 (#263): krok 2 – zájem o pozici = aktivní odeslání údajů zaměstnavateli (záznam s cílem). */
    private function recordConsentSent(string $loginName, int $jobId, $job): void {
        if (!\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled(\Access\Consent\ConsentConfig::FEATURE)) {
            return;
        }
        try {
            $companyId = $job->getCompanyId() !== null ? (int) $job->getCompanyId() : null;
            $this->container->get(\Events\Service\Consent\VisitorConsentService::class)
                ->recordSent($loginName, \Access\Consent\ConsentConfig::SEND_TO_EMPLOYER, $jobId, $companyId);
        } catch (\Throwable $e) {
            // evidence nesmí zabránit odeslání zájmu
        }
    }

    /** C1 (#263): smí firma vidět / odeslat údaje návštěvníka (není odvolaný souhlas)? Vypnutý přepínač → ano. */
    private function visitorDataVisible(string $visitorLoginName): bool {
        if (!\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled(\Access\Consent\ConsentConfig::FEATURE)) {
            return true;
        }
        try {
            return $this->container->get(\Events\Service\Consent\VisitorConsentService::class)->dataVisibleToOthers($visitorLoginName);
        } catch (\Throwable $e) {
            return true;
        }
    }
}
