<?php

namespace Events\Middleware\Events\Controler;

use Site\ConfigurationCache;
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
use Events\Model\Entity\VisitorProfileInterface;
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

use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\Attachment; 
use Pes\Mail\Assembly\StringAttachment;
use Pes\Mail\Assembly\Party;

use Access\Enum\RoleEnum;


/**
 * Description of NestedFilesUpload
 *
 * @author pes2704
 */
class VisitorProfileControler extends FrontControlerAbstract {

    /** pole souboru ve formulářích dokumentů profilu (+ hash loginu), DocumentControler */
    const UPLOADED_KEY = "visitor-document";
    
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
            JobRepo $job
            ) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
        $this->visitorProfileRepo = $visitorProfileRepo;
        $this->visitorJobRequestRepo = $visitorJobRequesRepo;        
        $this->documentRepo = $documentRepo;
        $this->representativeRepo = $representativeRepo;
        $this->jobRepo =  $job;
    }

    /**
     * POST visitor data
     *
     * @param ServerRequestInterface $request
     * @return type
     */
    public function addVisitorProfile(ServerRequestInterface $request) {
        if (($denied = $this->consentDenied($request)) !== null) {   // C1: bez souhlasu nic do profilu
            return $denied;
        }
        $loginAggregateCredentials = $this->statusSecurityRepo->get()->getLoginAggregate();
        if (!isset($loginAggregateCredentials)) {
            $response = (new ResponseFactory())->createResponse()->withStatus(401);  // Unathorized
        } else {
            $loginName = $loginAggregateCredentials->getLoginName();
            $visitorProfile = $this->visitorProfileRepo->get($loginName);
            if (!isset($visitorProfile)) {  // ?? odmítnutí, pokud profil existuje
                $visitorProfile = new VisitorProfile();
                $visitorProfile->setLoginLoginName($loginName);
                $this->hydrateVisitorProfile($request, $visitorProfile);
                $this->visitorProfileRepo->add($visitorProfile);
                $this->addFlashMessage("Profil uložen");
            } else {
                $this->addFlashMessage("Profil již existuje.", FlashSeverityEnum::WARNING);
            }
            $response =  $this->redirectSeeLastGet($request);
        }
        return $response;
    }
    
    public function updateVisitorProfile(ServerRequestInterface $request, $loginName) {
        if (($denied = $this->consentDenied($request)) !== null) {   // C1: bez souhlasu nic do profilu
            return $denied;
        }
        $loginAggregateCredentials = $this->statusSecurityRepo->get()->getLoginAggregate();
        if (!isset($loginAggregateCredentials)) {
            $response = (new ResponseFactory())->createResponse()->withStatus(401);  // Unathorized
        } else {
            $statusLoginName = $loginAggregateCredentials->getLoginName();
            if ($loginName !== $statusLoginName) {
                $response = (new ResponseFactory())->createResponse()->withStatus(401);  // Unathorized                
            } else {
//TODO: přidej kontrolu podle login name hash
//            $postLoginNameHash = (new RequestParams())->getParsedBodyParam($request, 'loginnamehash');
//            $loginameHash = ... vis status
                $visitorProfile = $this->visitorProfileRepo->get($loginName);
                if (!isset($visitorProfile)) {
                    $this->addFlashMessage("Profil neexistuje", FlashSeverityEnum::WARNING);
                } else {
                    $this->hydrateVisitorProfile($request, $visitorProfile);
                    $this->addFlashMessage("Profil uložen");
                }
                $response =  $this->redirectSeeLastGet($request);
            }
        }
        return $response;
    }
    private function hydrateVisitorProfile(ServerRequestInterface $request, VisitorProfileInterface $visitorProfile) {
        $requestParams = new RequestParams();
        $visitorProfile->setPrefix($requestParams->getParsedBodyParam($request, 'prefix'));
        $visitorProfile->setName($requestParams->getParsedBodyParam($request, 'name'));
        $visitorProfile->setSurname($requestParams->getParsedBodyParam($request, 'surname'));
        $visitorProfile->setPostfix($requestParams->getParsedBodyParam($request, 'postfix'));
        $visitorProfile->setPhone($requestParams->getParsedBodyParam($request, 'phone'));
        $visitorProfile->setCvEducationText($requestParams->getParsedBodyParam($request, 'cv-education-text'));
        $visitorProfile->setCvSkillsText($requestParams->getParsedBodyParam($request, 'cv-skills-text'));        
    }
 
    
             
    /**
     * POST events/v1/uploadvisitorfile – stará cesta ze stránek převzatých z VP online (#163). H2e: dokumenty jsou jen
     * v profilu (Můj profil → Pracovní údaje a dokumenty); nic se neukládá, routa se smaže s #163.
     */
    public function uploadVisitorFile(ServerRequestInterface $request) {
        $this->addFlashMessage("Soubor neuložen. Životopis, dopis a další dokumenty nahrajte v Můj profil → Pracovní údaje a dokumenty.",
                FlashSeverityEnum::WARNING);
        return $this->redirectSeeLastGet($request);
    }

    /**
     * C1 (#263): návštěvník bez platného souhlasu (vp.souhlasy) nesmí ukládat osobní, pracovní údaje ani dokumenty.
     * Vrací odpověď s výzvou, nebo null (smí).
     */
    private function consentDenied(ServerRequestInterface $request): ?\Psr\Http\Message\ResponseInterface {
        if (\Access\Consent\ConsentState::mayUsePersonalData($this->statusSecurityRepo->get())) {
            return null;
        }
        $this->addFlashMessage('Údaje do profilu lze ukládat až po udělení souhlasu se zpracováním osobních údajů – '
            . 'stránka „Souhlas se zpracováním osobních údajů“ (auth/v1/consent). Nic nebylo uloženo.', FlashSeverityEnum::WARNING);
        return $this->redirectSeeLastGet($request);
    }
}
