<?php
namespace Events\Component\ViewModel\Data;

use Component\ViewModel\ViewModelSingleItemAbstract;
use Component\ViewModel\ViewModelItemInterface;
use Events\Component\ViewModel\Data\RepresentativeTrait;

use Component\ViewModel\StatusViewModelInterface;

use Events\Model\Repository\DocumentRepoInterface;
use Events\Model\Entity\DocumentInterface;
use Pes\Model\Entity\EntityInterface;
use Events\Model\Entity\VisitorProfileInterface;
use Events\Model\Repository\VisitorProfileRepoInterface;
use Events\Model\Repository\VisitorProfileRepo;

use Events\Middleware\Events\Controler\VisitorProfileControler;

use Site\ConfigurationCache;



use Access\Enum\RoleEnum;

use ArrayIterator;
use Iterator;
use UnexpectedValueException;
use Exception;
/**
 * 
 */
class DocumentSingleViewModel extends ViewModelSingleItemAbstract implements ViewModelItemInterface {

    private $status;
    private $documentRepo;
    private $visitorProfileRepo;
    
    /**
     * 
     * @var DocumentInterface
     */
    private $document;

    use RepresentativeTrait;

    public function __construct(
            StatusViewModelInterface $status,
            DocumentRepoInterface $documentRepo,
            VisitorProfileRepoInterface $visitorProfileRepo
            ) {
        $this->status = $status;
        $this->documentRepo = $documentRepo;
        $this->visitorProfileRepo = $visitorProfileRepo;        
    }
    
    private function isAdministrator() {
        return ($this->status->getUserRole()== RoleEnum::EVENTS_ADMINISTRATOR);
    }
    
    public function receiveEntity(EntityInterface $entity) {
        if ($entity instanceof DocumentInterface) {
            $this->document = $entity;
        } else {
            $cls = DocumentInterface::class;
            $parCls = get_class($entity);
            throw new TypeError("Typ entity musí být $cls, předáno $parCls.");
        }
    }

    public function isDataEditable(): bool {
        $this->loadDocument();
        return $this->isAdministratorEditor();
    }
    
    private function loadDocument() {
        if (!isset($this->document)) {
            if ($this->getSingleRouteSegment()->getChildId()) {
                $this->document = $this->documentRepo->get($this->getSingleRouteSegment()->getChildId());      
            } else {
                throw new Exception;// exception s kódem, exception musí být odchycena v kontroleru a musí způsobit jiný response ? 204 No Content
            }
        }
    }
    
    public function getIterator(): ArrayIterator {                        
        //$requestedId = $this->getItemId();  // id documentu    // -----   z routy, netreba
        $parentId =  '';  // -----  !!! z routy  // POUZIT        
        $parentId =  $this->status->getUserLoginName();  //prihlasen (loginame) tj. id v nadrizene tabulce  visitorProfile  //NEPOUZIT
        //$parentId = 'visitor';
             // -----   z routy       
        
        //------------------------------------------------------
               // unikátní jména souborů pro upload
        $userHash = $this->status->getUserLoginHash();
        $accept = implode(", ", ConfigurationCache::eventsUploads()['upload.events.acceptedextensions']);
        $uploadedFilename = VisitorProfileControler::UPLOADED_KEY.$userHash;
        //-------------------------------------------------------------------------------------
        
        $this->loadDocument();
        $componentRouteSegment = 'events/v1/document';   //TODO: getRouteSegment() do abstractu - obdobně jako ve ViewModelFamilyAbstract

        $id = $this->document->getId();
        if (isset($id)) {
            $item = [
                //route
                'actionSave' => $componentRouteSegment."/$id",
//                'actionRemove' => $componentRouteSegment."/$id/remove",  !! příliš nebezpečná operace
                // data
                'fields' => [
                    'uploadedFilename' => $uploadedFilename,
                    'filename'    => $this->document->getDocumentFilename(),
                    'accept' => $accept, ],
                ];
        } elseif ($this->isDataEditable()) {
            $item = [
                //route
                'actionAdd' => $componentRouteSegment,
                // text
                'addHeadline' => 'Přidej dokument',                
                // data
                'fields' => [
                    'uploadedFilename' => $uploadedFilename,
                    'accept' => $accept, ],
                ];
        } else {
            $item = [];
        }
        
        $this->appendData($item);
        return parent::getIterator();        
        
    }
    
    
    
    
    
}    
