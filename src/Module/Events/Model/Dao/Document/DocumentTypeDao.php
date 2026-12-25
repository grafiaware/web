<?php

namespace Events\Model\Dao\Document;

use Events\Model\Dao\Lottery\LotteryQueryTrait;
use Pes\Model\Dao\DaoEditAbstract;

/**
 * H2c (#332) / H2d (#333): tabulka document_type. Odchylka ADR 001 (Dao + služba s poli, jako B1, B3, D1).
 */
class DocumentTypeDao extends DaoEditAbstract {

    use LotteryQueryTrait;

    public function getPrimaryKeyAttributes(): array {
        return ['code'];
    }

    public function getAttributes(): array {
        return ['code', 'title', 'offer_always', 'selectable', 'max_count', 'job_request', 'sort'];
    }

    public function getTableName(): string {
        return 'document_type';
    }
}
