<?php
namespace Events\Model\Dao;

use Pes\Model\Dao\DaoEditAutoincrementKeyInterface;
use Pes\Model\Dao\DaoWithReferenceInterface;
use Pes\Model\Dao\DaoEditAbstract;

use Pes\Model\Dao\DaoAutoincrementTrait;

/**
 * Description of CompanyDao
 *
 * @author vlse2610
 */
class CompanyDao  extends DaoEditAbstract implements  DaoEditAutoincrementKeyInterface, DaoWithReferenceInterface {

    use DaoAutoincrementTrait;

    public function getAutoincrementFieldName() {
        return 'id';
    }
    
    public function getPrimaryKeyAttributes(): array {
        return ['id'];
    }

    public function getAttributes(): array {
        return ['id', 'name', 'presented_name', 'registration_number', 'version_fk', 'published', 'source_company_id'];   // I0 (#181): IČ, zveřejnění, zdroj převzetí
    }
    
    public function getReferenceAttributes($referenceName): array {
        return [
            'company_version'=>['version_fk'=>'version']
        ][$referenceName];
    }
    
    public function getTableName(): string {
        return "company";
    }
}
