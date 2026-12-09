<?php
namespace Events\Component\ViewModel\Manage;

use Component\ViewModel\ViewModelAbstract;
use Component\ViewModel\StatusViewModelInterface;
use Events\Model\Repository\RepresentativeRepoInterface;
use Events\Model\Repository\CompanyRepoInterface;

use Events\Component\ViewModel\Manage\RepresentationActionViewModelInterface;
use Events\Model\Entity\RepresentativeInterface;

use Access\Enum\RoleEnum;
use Application\Feature\FeatureFlags;
use Events\Service\Company\CompanyYearService;

use ArrayIterator;

/**
 * Description of RepresentativeActionViewModel
 *
 * @author pes2704
 */
class RepresentationActionViewModel extends ViewModelAbstract implements RepresentationActionViewModelInterface {

    private $status;
    
    private $representativeRepo;
    
    private $companyRepo;

    public function __construct(
            StatusViewModelInterface $status,
            RepresentativeRepoInterface $representativeRepo,
            CompanyRepoInterface $companyRepo,
            private ?CompanyYearService $companyYear = null    // I0 (#181)
            ) {
        $this->status = $status;
        $this->representativeRepo = $representativeRepo;
        $this->companyRepo = $companyRepo;

    }
    
    private function isAdministrator() {
        return ($this->status->getUserRole()== RoleEnum::EVENTS_ADMINISTRATOR);
    }
    
    public function getIterator(): ArrayIterator {
        //TODO: Sv representative actions
        $representativeActions = $this->status->getRepresentativeActions();
        if (isset($representativeActions)) {
            $statusRepresesentative =  $representativeActions->getRepresentative();
            if (isset($statusRepresesentative)) {
                $companyId = $statusRepresesentative->getCompanyId();                
            } else {
                $dbRepresentatives = $this->getRepresentativesByLoginName($this->status->getUserLoginName());
                // automatická akce - nastaví proměnné pro template a NASTAVÍ REPRESENTATIVE DO REPRESENTATIVE ACTIONS (do statusu) 
                if(count($dbRepresentatives)==1) {
                    $statusRepresesentative = $dbRepresentatives[0];
                    $companyId = $statusRepresesentative->getCompanyId();
                } else {
                    $companyId = null;    // pro events administratora
                }
            }
            
            $editData = $representativeActions->getDataEditable();
            $companyName = isset($companyId) ? $this->companyRepo->get($statusRepresesentative->getCompanyId())->getDisplayName() : '';   // I0b (#247)
        }
        $placeholderKey = '';
        
        //TODO: nastavit automatocky hodnotu a selected pro select, pokud user není multirepresentative                     if (!$this->isMultiRepresentative()) {

        
        $array = [
            'loginName' => $this->status->getUserLoginName(),
            'userName' => $this->status->getUserNameForDisplay(),
            'isAdministrator' => $this->isAdministrator(),
            'idCompanyArray' => $this->createIdCompanyArray($this->status->getUserLoginName(), $placeholderKey, 'Vyberte zastupovanou firmu'),
            'selectedCompanyId' => $companyId,
            'placeholderValue' => $placeholderKey,
            'editData' => $editData,
            'companyName' => $companyName,
        ];
        return new ArrayIterator($array);        
    }
    
    public function isMultiRepresentative(): bool {
        return (count($this->getRepresentativesByLoginName($this->status->getUserLoginName())))>1 ? true : false;
    }
    
    /**
     * Generuje pole company id=>name, první položku vytvoří práznou (''=>'') pro select element required
     * @param type $loginName
     * @return type
     */
    private function createIdCompanyArray($loginName, $placeholderKey, $placeholderText) {
        $a = [];
        $a[$placeholderKey] = $placeholderText;  // klíč = hodnota první položky $idCompanyArray pro zajištění funkčnosti required select
        $representatives = $this->getRepresentativesByLoginName($loginName);
        foreach ($representatives as $representative) {
            /** @var RepresentativeInterface $representative */
            $company = $this->companyRepo->get($representative->getCompanyId());
            // I0 (#181): s přepínačem vp.firmy-rocniky jen firmy aktuálního ročníku, s rokem v popisku
            $a[$representative->getCompanyId()] = $company->getDisplayName() . ($this->yearFilter() ? ' (' . $company->getVersionFk() . ')' : '');
        }
        return $a;
    }
    
    private function getRepresentativesByLoginName($loginName): array {
        $representatives = $this->representativeRepo->findByLoginName($loginName);
        if (!$this->yearFilter()) {
            return $representatives;
        }
        $current = $this->companyYear->currentVersion();
        return array_values(array_filter($representatives, function (RepresentativeInterface $r) use ($current) {
            $company = $this->companyRepo->get($r->getCompanyId());
            return isset($company) && (string) $company->getVersionFk() === $current;
        }));
    }

    /** I0 (#181): výběr zastupované firmy jen z aktuálního ročníku – se zapnutým přepínačem vp.firmy-rocniky. */
    private function yearFilter(): bool {
        return isset($this->companyYear) && FeatureFlags::fromConfiguration()->isEnabled('vp.firmy-rocniky');
    }
}
