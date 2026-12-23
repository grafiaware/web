<?php
namespace Events\Component\ViewModel\Data;

use Component\ViewModel\ViewModelFamilyItemAbstract;

use Component\ViewModel\StatusViewModelInterface;
use Events\Model\Repository\JobRepoInterface;
use Events\Model\Repository\VisitorJobRequestRepoInterface;
use Events\Model\Repository\VisitorProfileRepoInterface;
use Events\Model\Repository\RepresentativeRepoInterface;
use Events\Model\Entity\VisitorJobRequestInterface;
use Events\Model\Entity\VisitorProfileInterface;
use Pes\Model\Entity\EntityInterface;


use Access\Enum\RoleEnum;

use UnexpectedValueException;
use LogicException;
use TypeError;
use ArrayIterator;

/**
 * Description of RepresentativeActionViewModel
 *
 * @author pes2704
 */
class JobFamilyJobRequestViewModel extends ViewModelFamilyItemAbstract {
    
    private $status;
    private $jobRepo;
    private $jobRequestRepo;
    private $visitorProfileRepo;

    /** @var RepresentativeRepoInterface */
    private $representativeRepo;

    use JobRequestAccessTrait;   // #171: kdo smí vidět zájem o pozici


    /**
     * @var VisitorJobRequestInterface
     */
    private $jobRequest;
    private $visitorProfile;

    public function __construct(
            StatusViewModelInterface $status,
            JobRepoInterface $jobRepo,
            VisitorJobRequestRepoInterface $jobRequestRepo,
            VisitorProfileRepoInterface $visitorProfileRepo,
            RepresentativeRepoInterface $representativeRepo
            ) {
        $this->status = $status;
        $this->jobRepo = $jobRepo;
        $this->jobRequestRepo = $jobRequestRepo;
        $this->visitorProfileRepo = $visitorProfileRepo;
        $this->representativeRepo = $representativeRepo;
    }
    
    /** H2d (#333): dokumenty zájmu o pozici (volitelné – bez služby se dokumenty nezobrazují) */
    private ?\Events\Service\Document\JobRequestDocumentService $documents = null;

    public function setDocuments(\Events\Service\Document\JobRequestDocumentService $documents): void {
        $this->documents = $documents;
    }

    private function documentsEnabled(): bool {
        return isset($this->documents) && \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.zajem-dokumenty');
    }

    /**
     * H2d: dokumenty uloženého zájmu pro šablonu – zástupce firmy jen předané firmě, autor a administrátor všechny;
     * autor navíc dokumenty z profilu k doplnění a akce.
     */
    private function savedDocumentsData(): array {
        if (!$this->documentsEnabled()) {
            return [];
        }
        $jobId = $this->getFamilyRouteSegment()->getParentId();
        $login = (string) $this->jobRequest->getLoginLoginName();
        $base = "events/v1/job/$jobId/jobrequest/$login/document";
        $rows = $this->documents->list($this->jobRequest, $this->isRepresentative());
        foreach ($rows as &$row) {
            $row['href'] = "$base/{$row['id']}/file";
            $row['inline'] = in_array(strtolower((string) $row['mimetype']), \Events\Service\Document\DocumentFile::INLINE_MIMETYPES, true);
        }
        unset($row);
        $data = ['documents' => $rows];
        if ($this->isJobRequestCreator($login)) {
            $this->loadVisitorProfile();
            $data['documentActions'] = [
                'add' => $base,
                'send' => "$base/send",
                'removeBase' => $base,
                'attachable' => isset($this->visitorProfile) ? $this->documents->attachable($this->jobRequest, $this->visitorProfile) : [],
                'canAddMore' => count($rows) < $this->documents->maxDocuments(),
                'max' => $this->documents->maxDocuments(),
                'unsent' => count(array_filter($rows, fn($r) => $r['sent'] === null)),
            ];
        }
        return $data;
    }

    /** H2d: dokumenty z profilu k výběru ve formuláři nového zájmu. */
    private function newDocumentsData(): array {
        if (!$this->documentsEnabled() || !isset($this->visitorProfile)) {
            return [];
        }
        return [
            'profileDocuments' => $this->documents->attachable(new \Events\Model\Entity\VisitorJobRequest(), $this->visitorProfile),
            'profileDocumentsSelected' => $this->documents->defaultSelection($this->visitorProfile),
            'profileDocumentsMax' => $this->documents->maxDocuments(),
        ];
    }

    private function isAdministrator() {
        return ($this->status->getUserRole() == RoleEnum::EVENTS_ADMINISTRATOR);
    }
    
    private function isRepresentative() {
        return ($this->status->getUserRole() == RoleEnum::REPRESENTATIVE);
    }
    
    private function isVisitor() {
        return ($this->status->getUserRole() == RoleEnum::VISITOR);
    }
    
    private function isJobRequestCreator($jobRequestLoginName) {
        return ($this->status->getUserRole() == RoleEnum::VISITOR AND $this->status->getUserLoginName() == $jobRequestLoginName );
    }

    /**
     * Přihlášen user s rolí visitor, má vytvořený profil, neexistuje job request a přihlašovací jméno je shodné s loginName (childId) požadovaného jobFamilyJobrequest.
     * @return bool
     */
    public function isDataEditable(): bool {
        // !! isItemEditable() mus načíst data - jinde se nato spoléhám
        $this->loadJobRequest(); 
        $this->loadVisitorProfile();
        return $this->isVisitor() && isset($this->visitorProfile) && !isset($this->jobRequest) && $this->isJobRequestCreator($this->getFamilyRouteSegment()->getChildId());
    }
    
    public function receiveEntity(EntityInterface $entity) {
        if ($entity instanceof VisitorJobRequestInterface) {
            $this->jobRequest = $entity;
            $this->getFamilyRouteSegment()->setChildId($this->jobRequest->getLoginLoginName());            
        } else {
            $cls = VisitorJobRequestInterface::class;
            $parCls = get_class($entity);
            throw new TypeError("Typ entity musí být $cls, předáno $parCls.");
        }
    }
    
    //TODO: SV test a exception do rodičovské metody
    private function loadJobRequest() {
        if (isset($this->jobRequest)) {
            return;
        }
        if ($this->getFamilyRouteSegment()->hasChildId()) {
            if (null===$this->jobRepo->get($this->getFamilyRouteSegment()->getParentId())) {
                throw new UnexpectedValueException("The child entity has no requested parent.");
            }
            $this->jobRequest = $this->jobRequestRepo->get($this->getFamilyRouteSegment()->getChildId(), $this->getFamilyRouteSegment()->getParentId());     // get(loginname, jobid)
// job request je speciální - když není request, do formuláře se předvyplní data z profilu => nevadí, že není request a přitom někdo volá komponent s childId
//            if (!isset($this->jobRequest)) {
//                    throw new UnexpectedValueException("There is no requested child entity.");// exception s kódem, exception musí být odchycena v kontroleru a musí způsobit jiný response ? 204 No Content
//            }                
        } else {
            throw new UnexpectedValueException("There is no required child entity ID in the route..");// exception s kódem, exception musí být odchycena v kontroleru a musí způsobit jiný response ? 204 No Content
        }
    }
    
    /**
     * Načte profil právě přihlášeného návštěvníka
     */
    private function loadVisitorProfile() {
        if (isset($this->visitorProfile)) {
            return;
        }
        $loginLoginName = $this->status->getUserLoginName();
        if (isset($loginLoginName)) {
            $this->visitorProfile = $this->visitorProfileRepo->get($loginLoginName);
        }
    }


    public function getIterator(): ArrayIterator {
         $this->loadJobRequest();
        $visitorEmail = $this->status->getUserEmail();

        if ($this->getFamilyRouteSegment()->hasChildId()) {   // požaduji job request
            if(isset($this->jobRequest) && !$this->canSeeJobRequest($this->getFamilyRouteSegment()->getParentId(), $this->getFamilyRouteSegment()->getChildId())) {
                // #171: uložený zájem vidí jen jeho autor, zástupce firmy pozice a administrátor
                $item = [];
            } elseif(isset($this->jobRequest)) {    // job request již byl uložen
                if($this->canSeeAllJobRequests($this->getFamilyRouteSegment()->getParentId()) && $this->isRepresentative()) {  // #171: jen zástupce firmy pozice  // jen podle role, nezjišťuji jestli reprezentuje company - nemám company repo a v kontoleru se automaticky odesílá právě přuhlášenému reprezentantovi
                    $buttonAction = $this->getFamilyRouteSegment()->getSavePath()."/send";  // routa s id job requestu doplněná o /send
                    $buttonTitle = 'Chci odeslat uložený zájem o pozici na svůj e-mail';
                }
                $item = [
                //route
                'actionSpecific' => $buttonAction ?? null,  // action representanta=send, action ostatních není
                'titleSpecific' => $buttonTitle ?? null,
                // data
                'fields' => [
                        'prefix' =>   $this->jobRequest->getPrefix(),
                        'name' =>     $this->jobRequest->getName(),
                        'surname' =>  $this->jobRequest->getSurname(),
                        'postfix' =>  $this->jobRequest->getPostfix(),
                        'phone' =>    $this->jobRequest->getPhone(),                    
                        'email' => $this->jobRequest->getEmail(),
                        'cvEducationText' =>  $this->jobRequest->getCvEducationText(),
                        'cvSkillsText' =>     $this->jobRequest->getCvSkillsText(),
                    ] + $this->savedDocumentsData(),
                ];
            } elseif ($this->isDataEditable()) {   // job request ještě nebyl uložen a uživatel může editovat = má profil a nemá request
                // job request se předvyplní z profilu 
                // profil se čte pro přihlášeného visitora
                    $item = [
                        //route
                        'actionSpecific' => $this->getFamilyRouteSegment()->getAddPath(),  // actionSpecific je ve výchozím stavu enabled - uživatel nemusí v datech nic měnit, jen uloží
                        'titleSpecific' => 'Odeslat zájem o pozici',
                        // text
                        'addHeadline' => 'Nový zájem o pozici',                
                        'fieldsInfoText' => 'Zájem o pozici je předvyplněn údaji z vašeho profilu návštěvníka. Před odesláním můžete údaje upravit.',
                        // data
                        'fields' => [
                            'prefix' => $this->visitorProfile->getPrefix(),
                            'name' =>     $this->visitorProfile->getName(),
                            'surname' =>  $this->visitorProfile->getSurname(),
                            'postfix' =>  $this->visitorProfile->getPostfix(),
                            'phone' =>    $this->visitorProfile->getPhone(),                    
                            'email' => $visitorEmail,   // email z registrace
                            'cvEducationText' =>  $this->visitorProfile->getCvEducationText(),
                            'cvSkillsText' =>     $this->visitorProfile->getCvSkillsText(),                        
                        ] + $this->newDocumentsData(),
                        ];
            } else {
                $item = [
                    // text
                        'fieldsInfoText' => 'Odeslat zájem o pozici může jen přihlášený návštěvník s vytvořeným profilem. Vyplňte svůj profil návštěvníka.',
                    // data - není proměná fields - použije se šablona noData
                    ];                     
            }
        }      
        
        $this->appendData($item ?? []);
        return parent::getIterator();          
    }
}
