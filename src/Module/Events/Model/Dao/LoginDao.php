<?php
namespace Events\Model\Dao;


use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditKeyDbVerifiedInterface;


/**
 * Description of LoginDao
 *
 * @author pes2704
 */
class LoginDao extends DaoEditAbstract implements DaoEditKeyDbVerifiedInterface {

    public function getPrimaryKeyAttributes(): array {
        return ['login_name'];
    }

    public function getAttributes(): array {
        return ['login_name',
                'deleted_due_to_auth',
                'auth_role',
                'created',
                'updated'
            ];
    }

    public function getTableName(): string {
        return 'login';
    }

}
