<?php
namespace Events\Model\Entity;

use Pes\Model\Entity\PersistableEntityAbstract;
use Events\Model\Entity\CompanyInterface;

/**
 * Description of Company
 *
 * @author vlse2610
 */
class Company  extends PersistableEntityAbstract implements CompanyInterface {

    private $id; //NOT NULL
    
    private $name;
   
    private $versionFk; //NOT NULL

    /** I0b (#247): název pro prezentaci, když se liší od jména podle rejstříku (name), jinak null. */
    private $presentedName;

    /** I0 (#181): IČ z veřejného rejstříku – určuje firmu napříč ročníky (zůstává při přejmenování). */
    private $registrationNumber;

    /** I0: firma zveřejněná (převzatá firma 0 do zveřejnění zástupcem). */
    private $published = 1;

    /** I0: id firmy, ze které byla převzata (předchozí ročník), jinak null. */
    private $sourceCompanyId;
    
    /**
     * 
     * @return string
     */
    public function getId() {
        return $this->id;
    }
    
    /**
     * 
     * @return string|null
     */
    public function getName()  {
        return $this->name;
    }
    
    /**
     * 
     * @return string
     */
    public function getVersionFk() {
        return $this->versionFk;
    }

    /**
     *
     * @param string $id
     * @return CompanyInterface
     */
    public function setId($id): CompanyInterface {
        $this->id = $id;
        return $this;
    }
    
    /**
     *
     * @param string $name
     * @return CompanyInterface
     */
    public function setName($name): CompanyInterface {
        $this->name = $name;
        return $this;
    }

    /**
     * 
     * @param string $versionFk
     * @return CompanyInterface
     */
    public function setVersionFk($versionFk): CompanyInterface {
        $this->versionFk = $versionFk;
        return $this;
    }

    public function getPresentedName() {
        return $this->presentedName;
    }

    public function setPresentedName($presentedName): CompanyInterface {
        $presentedName = $presentedName === null ? null : trim((string) $presentedName);
        $this->presentedName = $presentedName === '' ? null : $presentedName;
        return $this;
    }

    public function getDisplayName() {
        return $this->presentedName ?? $this->name;
    }

    public function getRegistrationNumber() {
        return $this->registrationNumber;
    }

    public function setRegistrationNumber($registrationNumber): CompanyInterface {
        $this->registrationNumber = $registrationNumber;
        return $this;
    }

    public function getPublished() {
        return $this->published;
    }

    public function setPublished($published): CompanyInterface {
        $this->published = $published;
        return $this;
    }

    public function getSourceCompanyId() {
        return $this->sourceCompanyId;
    }

    public function setSourceCompanyId($sourceCompanyId): CompanyInterface {
        $this->sourceCompanyId = $sourceCompanyId;
        return $this;
    }
}

