<?php
namespace Events\Component\ViewModel\Data;

use Component\ViewModel\ViewModelSingleItemAbstract;

use Component\ViewModel\StatusViewModelInterface;
use Events\Component\ViewModel\Data\RepresentativeTrait;

use Events\Model\Repository\CompanyRepoInterface;
use Events\Model\Entity\CompanyInterface;
use Pes\Model\Entity\EntityInterface;

use ArrayIterator;
use Exception;
use TypeError;

/**
 * Description of RepresentativeActionViewModel
 *
 * @author pes2704
 */
class CompanySingleItemViewModel extends ViewModelSingleItemAbstract {

    private $status;  
    
    private $companyRepo;
    
    /**
     * 
     * @var CompanyInterface
     */
    private $company;
    
    public function __construct(
            StatusViewModelInterface $status,
            CompanyRepoInterface $companyRepo
            ) {
        $this->status = $status;
        $this->companyRepo = $companyRepo;
    }
    
    use RepresentativeTrait;
        
    public function receiveEntity(EntityInterface $entity) {
        if ($entity instanceof CompanyInterface) {
            $this->company = $entity;
        } else {
            $cls = CompanyInterface::class;
            $parCls = get_class($entity);
            throw new TypeError("Typ entity musí být $cls, předáno $parCls.");
        }
    }

    public function isDataEditable(): bool {
        $this->loadCompany();
        return $this->isAdministratorEditor();
    }
    
    private function isCompanyRepresentative($companyId) {
        return ($this->getStatusRepresentativeDataEditable() AND $this->getStatusRepresentativeCompanyId()==$companyId);
    }

    private function loadCompany() {
        if (!isset($this->company)) {
            if ($this->getSingleRouteSegment()->getChildId()) {
                $this->company = $this->companyRepo->get($this->getSingleRouteSegment()->getChildId());     
                        } else {
                throw new Exception;// exception s kódem, exception musí být odchycena v kontroleru a musí způsobit jiný response ? 204 No Content
            }
        }
    }
    
    public function getIterator(): ArrayIterator {
        $this->loadCompany();
        $componentRouteSegment = 'events/v1/company';   //TODO: getRouteSegment() do abstractu - obdobně jako ve ViewModelFamilyAbstract

        $id = $this->company->getId();
        if (isset($id)) {
            $item = [
                //route
                'actionSave' => $componentRouteSegment."/$id",
//                'actionRemove' => $componentRouteSegment."/$id/remove",  !! příliš nebezpečná operace
                // data
                'fields' => ['name' => $this->company->getName(), 'version_fk'=> $this->company->getVersionFk(),
                    'presented_name' => $this->company->getPresentedName(),     // I0b (#247)
                    'presentedNameEditable' => \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.prezentacni-nazev')],
                ];
        } elseif ($this->isDataEditable()) {
            $item = [
                //route
                'actionAdd' => $componentRouteSegment,
                // text
                'addHeadline' => 'Přidej firmu',                
                // data
                // version_fk musí být nastavena vždy (fk), hodnota je získána z query a company je hydratována v CompanySingleListViewModel->newListEntity()
                'fields' => ['version_fk'=> $this->company->getVersionFk(),      //TODO: SV QUERY - testovací implementace
                    'presentedNameEditable' => \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.prezentacni-nazev')],
                ];
        } else {
            $item = [];
        }
        
        $this->appendData($item);
        return parent::getIterator();
    }
}
