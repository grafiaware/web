<?php

namespace Events\Model\Dao\Document;

use Events\Model\Dao\Lottery\LotteryQueryTrait;
use Pes\Model\Dao\DaoAutoincrementTrait;
use Pes\Model\Dao\DaoEditAutoincrementKeyInterface;
use Pes\Model\Dao\DaoEditAbstract;

/**
 * H2c (#332) / H2d (#333): tabulka visitor_profile_document. Odchylka ADR 001 (Dao + služba s poli, jako B1, B3, D1).
 */
class VisitorProfileDocumentDao extends DaoEditAbstract implements DaoEditAutoincrementKeyInterface {

    use DaoAutoincrementTrait;
    use LotteryQueryTrait;

    public function getAutoincrementFieldName() {
        return 'id';
    }

    public function getPrimaryKeyAttributes(): array {
        return ['id'];
    }

    public function getAttributes(): array {
        return ['id', 'visitor_profile_login_login_name', 'document_id', 'document_type_code', 'label', 'job_request', 'sort', 'created'];
    }

    public function getTableName(): string {
        return 'visitor_profile_document';
    }
}
