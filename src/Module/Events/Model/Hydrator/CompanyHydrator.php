<?php
namespace Events\Model\Hydrator;

use Pes\Model\Hydrator\HydratorInterface;
use Pes\Model\Hydrator\TypeHydratorAbstract;
use Pes\Model\Entity\EntityInterface;
use ArrayAccess;

use Events\Model\Entity\CompanyInterface;

/**
 * Description of CompanyHydrator
 *
 * @author
 */
class CompanyHydrator extends TypeHydratorAbstract implements HydratorInterface {

    /**
     *
     * @param CompanyInterface $company
     * @param ArrayAccess $rowData
     */
    public function hydrate( EntityInterface $company, ArrayAccess $rowData) {
        /** @var CompanyInterface $company */
        $company
            ->setId( $this->getPhpValue ( $rowData, 'id') )   
            ->setName( $this->getPhpValue( $rowData, 'name' ) )
            ->setPresentedName( $this->getPhpValue( $rowData, 'presented_name' ) )     // I0b (#247)
            ->setVersionFk( $this->getPhpValue( $rowData, 'version_fk' ) )
            ->setRegistrationNumber( $this->getPhpValue( $rowData, 'registration_number' ) )    // I0 (#181)
            ->setPublished( $this->getPhpValue( $rowData, 'published' ) )
            ->setSourceCompanyId( $this->getPhpValue( $rowData, 'source_company_id' ) );
    } 
    
    
    /**
     *
     * @param CompanyInterface $company
     * @param ArrayAccess $rowData
     */
    public function extract(EntityInterface $company, ArrayAccess $rowData) {
        /** @var CompanyInterface $company */
        // id je autoincrement       
        $this->setSqlValue( $rowData, 'name', $company->getName() );
        $this->setSqlValue( $rowData, 'presented_name', $company->getPresentedName() );    // I0b (#247)
        $this->setSqlValue( $rowData, 'version_fk', $company->getVersionFk() );
        $this->setSqlValue( $rowData, 'registration_number', $company->getRegistrationNumber() );   // I0 (#181)
        $this->setSqlValue( $rowData, 'published', $company->getPublished() ?? 1 );
        $this->setSqlValue( $rowData, 'source_company_id', $company->getSourceCompanyId() );
    }

}