<?php

namespace Events\Model\Dao\Scan;

use Events\Model\Dao\Lottery\LotteryQueryTrait;
use Pes\Model\Dao\DaoAutoincrementTrait;
use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditAutoincrementKeyInterface;

/**
 * B1 (#234): evidence skenů vstupenek (visitor_scan). Deklarovaná odchylka ADR 001 (Dao + služba s poli, jako D1).
 */
class VisitorScanDao extends DaoEditAbstract implements DaoEditAutoincrementKeyInterface {

    use DaoAutoincrementTrait;
    use LotteryQueryTrait;

    public function getAutoincrementFieldName() {
        return 'id';
    }

    public function getPrimaryKeyAttributes(): array {
        return ['id'];
    }

    public function getAttributes(): array {
        return ['id', 'visitor_login', 'station_login', 'station_name', 'station_kind', 'staff_person', 'company_id_fk',
            'scanned', 'created', 'repeated', 'test'];
    }

    public function getTableName(): string {
        return 'visitor_scan';
    }
}
