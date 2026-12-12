<?php
declare(strict_types=1);

namespace Test\Unit\Events\LoginSync;

use Events\Model\Entity\Login;
use Events\Model\Entity\LoginInterface;
use Events\Model\Repository\LoginRepoInterface;
use Events\Service\LoginService;
use PHPUnit\Framework\TestCase;

/** Z1b (#249): úplná synchronizace events.login podle účtů z auth. */
final class LoginServiceSyncTest extends TestCase {

    private function repo(array $logins): LoginRepoInterface {
        return new class($logins) implements LoginRepoInterface {
            /** @var array<string, LoginInterface> */
            public array $items = [];
            public function __construct(array $logins) {
                foreach ($logins as $l) { $this->items[$l->getLoginName()] = $l; }
            }
            public function get(string $loginName): ?LoginInterface {
                foreach ($this->items as $l) { if ($l->getLoginName() === $loginName) { return $l; } }
                return null;
            }
            public function add(LoginInterface $login) { $this->items[$login->getLoginName()] = $login; }
            public function findAll(): array { return array_values($this->items); }
            public function remove(LoginInterface $login) {}
            public function flush(): void {}
        };
    }

    private function login(string $name, ?string $role, string $deleted = '0'): Login {
        return (new Login())->setLoginName($name)->setAuthRole($role)->setDeletedDueToAuth($deleted);
    }

    public function testAddsMissingUpdatesRoleMarksExtra(): void {
        $repo = $this->repo([
            $this->login('stejny', 'visitor'),
            $this->login('zmena', 'visitor'),
            $this->login('navic', 'visitor'),
            $this->login('stary_deleted_20260101_000000', null, '1'),
        ]);
        $res = (new LoginService($repo))->synchronizeWithAuth([
            'stejny' => 'visitor',
            'zmena' => 'representative',
            'novy' => 'representative',
            'bez_role' => null,
        ]);
        $this->assertSame(['added' => 2, 'removed' => 1, 'roleChanged' => 1], $res);
        $this->assertSame('representative', $repo->get('zmena')->getAuthRole());
        $this->assertSame('representative', $repo->get('novy')->getAuthRole());
        $this->assertSame('0', (string) $repo->get('novy')->getDeletedDueToAuth());
        $this->assertNull($repo->get('bez_role')->getAuthRole());
        $this->assertNull($repo->get('navic'), 'přejmenován jako smazaný');
        $marked = array_values(array_filter($repo->findAll(), fn($l) => str_starts_with($l->getLoginName(), 'navic_deleted_')));
        $this->assertCount(1, $marked);
        $this->assertSame('1', (string) $marked[0]->getDeletedDueToAuth());
    }

    public function testSecondRunChangesNothing(): void {
        $repo = $this->repo([]);
        $s = new LoginService($repo);
        $auth = ['a' => 'visitor', 'b' => 'representative'];
        $this->assertSame(['added' => 2, 'removed' => 0, 'roleChanged' => 0], $s->synchronizeWithAuth($auth));
        $this->assertSame(['added' => 0, 'removed' => 0, 'roleChanged' => 0], $s->synchronizeWithAuth($auth));
    }

    public function testAddUserKeepsRoleWhenUnknown(): void {
        $repo = $this->repo([$this->login('a', 'representative')]);
        $s = new LoginService($repo);
        $s->setAddUserNameToEventsLogin('a');
        $this->assertSame('representative', $repo->get('a')->getAuthRole());
        $s->setAddUserNameToEventsLogin('a', 'visitor');
        $this->assertSame('visitor', $repo->get('a')->getAuthRole());
    }
}
