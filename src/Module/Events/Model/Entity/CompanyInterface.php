<?php
namespace Events\Model\Entity;

use Pes\Model\Entity\PersistableEntityInterface;


/**
 *
 * @author vlse2610
 */
interface CompanyInterface   extends PersistableEntityInterface {
    
    /**
     * 
     * @return string
     */
    public function getId();   
    
    /**
     * 
     * @return string|null
     */
    public function getName();
    
    /**
     * 
     * @return string
     */
    public function getVersionFk();
     
    /**
     * 
     * @param type $id
     * @return CompanyInterface
     */
    public function setId($id): CompanyInterface;
    
    /**
     * 
     * @param string $name
     * @return CompanyInterface
     */  
    public function setName(  $name ): CompanyInterface;
    
    /**
     * 
     * @param string $versionFk
     * @return CompanyInterface
     */
    public function setVersionFk($versionFk): CompanyInterface;

    /** I0b (#247): název, pod kterým se vystavovatel prezentuje, nebo null (pak se zobrazuje getName() – jméno podle rejstříku). */
    public function getPresentedName();

    public function setPresentedName($presentedName): CompanyInterface;

    /** I0b (#247): název k zobrazení a k hledání souborů firmy (prezentace, stánek) – presented_name, jinak name. */
    public function getDisplayName();

    /** I0 (#181): IČ z veřejného rejstříku, nebo null. */
    public function getRegistrationNumber();

    public function setRegistrationNumber($registrationNumber): CompanyInterface;

    /** I0: 1 = zveřejněná, 0 = převzatá a dosud nezveřejněná. */
    public function getPublished();

    public function setPublished($published): CompanyInterface;

    /** I0: id firmy předchozího ročníku, ze které byla převzata, nebo null. */
    public function getSourceCompanyId();

    public function setSourceCompanyId($sourceCompanyId): CompanyInterface;
}
