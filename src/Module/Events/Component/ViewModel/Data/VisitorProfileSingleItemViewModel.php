<?php
namespace Events\Component\ViewModel\Data;

use Site\ConfigurationCache;

use Component\ViewModel\StatusViewModelInterface;

use Component\ViewModel\ViewModelSingleItemAbstract;
use Component\ViewModel\ViewModelItemInterface;

use Events\Model\Repository\VisitorProfileRepoInterface;

use Events\Model\Entity\VisitorProfileInterface;
use Events\Model\Entity\DocumentInterface;

use Events\Middleware\Events\Controler\VisitorProfileControler;
use Pes\Model\Entity\EntityInterface;

use Access\Enum\RoleEnum;
use ArrayIterator;

/**
 * 
 */
class VisitorProfileSingleItemViewModel extends ViewModelSingleItemAbstract implements ViewModelItemInterface {

    private $status;
    private $visitorProfileRepo;

    /**
     * 
     * @var VisitorProfileInterface
     */
    private $visitorProfile;

    public function __construct(
            StatusViewModelInterface $status,
            VisitorProfileRepoInterface $visitorProfileRepo
            ) {
        $this->status = $status;
        $this->visitorProfileRepo = $visitorProfileRepo;
    }    
    
    
     private function isAdministrator() {
        return ($this->status->getUserRole() == RoleEnum::EVENTS_ADMINISTRATOR);
    }

    private function isVisitor() {
        return ($this->status->getUserRole() == RoleEnum::VISITOR);
    }
    
    private function isProfileCreator() {
        $requestedLogName = $this->getSingleRouteSegment()->getChildId();
        return ($this->isVisitor() && $this->status->getUserLoginName() == $requestedLogName );
    }
    
    #[\Override]
    public function receiveEntity(EntityInterface $entity) {
        if ($entity instanceof VisitorProfileInterface) {
            $this->visitorProfile = $entity;
            $this->getSingleRouteSegment()->setChildId($this->visitorProfile->getLoginLoginName());            
        } else {
            $cls = VisitorProfileInterface::class;
            $parCls = get_class($entity);
            throw new TypeError("Typ entity musí být $cls, předáno $parCls.");
        }
    }
    
    #[\Override]
    public function isDataEditable(): bool {
        $this->loadVisitorProfile();
        return $this->isVisitor() || $this->isAdministrator();
    }
    
    private function loadVisitorProfile() {
        if (!isset($this->visitorProfile)) {
            if ($this->getSingleRouteSegment()->hasChildId()) {
                $childId = $this->getSingleRouteSegment()->getChildId();
                $this->visitorProfile = $this->visitorProfileRepo->get($childId);     
            } else {
                throw new Exception;// exception s kódem, exception musí být odchycena v kontroleru a musí způsobit jiný response ? 204 No Content
            }
        }
    }    
    
    public function getIterator(): ArrayIterator {
        
//        $isAdministrator = $this->isAdministrator();
//        $editable =  $this->isAdministrator() || $this->isCurrentVisitor();
//                //$userHash = $loginAggregate->getLoginNameHash();
//                $userHash =  $this->status->getUserLoginHash();
//                $accept = implode(", ", ConfigurationCache::eventsUploads()['upload.events.acceptedextensions']);
//                $uploadedCvFilename = VisitorProfileControler::UPLOADED_KEY_CV.$userHash;
//                $uploadedLetterFilename = VisitorProfileControler::UPLOADED_KEY_LETTER.$userHash;
//
//            //------------------------------------------------------------------
//
//                /** @var StatusViewModelInterface $statusViewModel */
//                $role = $this->status->getUserRole();
// 

//                $documents = [
//                    'visitorDocumentCvFilename' => isset($visitorDocumentCv) ? $visitorDocumentCv->getDocumentFilename() : '',
//                    'visitorDocumentLetterFilename' => isset($visitorDocumentLetter) ? $visitorDocumentLetter->getDocumentFilename() : '',
//                    'visitorDocumentCvId' => isset($visitorDocumentCv) ? $visitorDocumentCv->getId() : '',
//                    'visitorDocumentLetterId' => isset($visitorDocumentLetter) ? $visitorDocumentLetter->getId() : '',
//
//                    'editable' => $editable, 
//                    'uploadedCvFilename' => ($uploadedCvFilename) ?? '',
//                    'uploadedLetterFilename' => ($uploadedLetterFilename) ?? '',
//                    'accept' => $accept ?? ''
//
//                ];
//                $nn = 'Balíček pracovních údajů';
//
//                if (isset($this->visitorProfile)) {
//                    $item = [
//                        'cvEducationText' =>  $this->visitorProfile->getCvEducationText(),
//                        'cvSkillsText' =>     $this->visitorProfile->getCvSkillsText(),
//                        'name' =>     $this->visitorProfile->getName(),
//                        'phone' =>    $this->visitorProfile->getPhone(),
//                        'postfix' =>  $this->visitorProfile->getPostfix(),
//                        'prefix' =>   $this->visitorProfile->getPrefix(),
//                        'surname' =>  $this->visitorProfile->getSurname(),
//                        'visitorEmail' => $visitorEmail,
//
//                        ];
//                } else {
//                    $item = [
//                        'loginName_proInsert'=> $loginName,
//                        ];
//                }             
                                  
        $this->loadVisitorProfile();
        $visitorEmail = $this->status->getUserEmail();

        if ($this->getSingleRouteSegment()->hasChildId() && isset($this->visitorProfile)) {
            $item = [
                //route
                'actionSave' => $this->getSingleRouteSegment()->getSavePath(),
//                'actionRemove' => $this->getSingleRouteSegment()->getRemovePath(),
                'id' => $this->getSingleRouteSegment()->getChildId(),
                // data
                'fields' => [
                        'cvEducationText' =>  $this->visitorProfile->getCvEducationText(),
                        'cvSkillsText' =>     $this->visitorProfile->getCvSkillsText(),
                        'name' =>     $this->visitorProfile->getName(),
                        'phone' =>    $this->visitorProfile->getPhone(),
                        'postfix' =>  $this->visitorProfile->getPostfix(),
                        'prefix' =>   $this->visitorProfile->getPrefix(),
                        'surname' =>  $this->visitorProfile->getSurname(),
                        'visitorEmail' => $visitorEmail,
                    ],
                ];
        } elseif ($this->isDataEditable()) {
            $item = [
                //route
                'actionAdd' => $this->getSingleRouteSegment()->getAddPath(),
                'titleAdd' => 'Uložit údaje profilu',
                // text
                'addHeadline' => 'Nový profil návštěvníka',                
                // data
                'fields' => [
                        'visitorEmail' => $visitorEmail,                    
                ],
                ];
        }        
        
        $this->appendData($item ?? []);
        return parent::getIterator();  
    }
    
########################

    
    
    
}    
