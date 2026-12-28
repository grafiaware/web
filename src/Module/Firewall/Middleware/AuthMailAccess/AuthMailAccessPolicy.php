<?php

namespace Firewall\Middleware\AuthMailAccess;

use Build\Service\Access\GlobalBuildOperator;
use Firewall\Middleware\OperatorAccess\OperatorAccessPolicy;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use Mail\TestMode\MailTesterAccount;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Pravidla přístupu k /authmail.
 *
 * Operátor: role build_operator v session, nebo HTTP Basic / formulář účtu global_build_operator.
 * Tester: jen při zapnutém testovacím režimu, HTTP Basic účtem z ConfigurationMail.local.php,
 * a jen čtení schránek plus označení zprávy za přečtenou.
 */
final class AuthMailAccessPolicy {

    public const ACCESS_OPERATOR = 'operator';
    public const ACCESS_TESTER = 'tester';

    private OperatorAccessPolicy $operatorPolicy;

    public function __construct(?OperatorAccessPolicy $operatorPolicy = null) {
        $this->operatorPolicy = $operatorPolicy ?? new OperatorAccessPolicy(OperatorArea::authMail());
    }

    public function operatorPolicy(): OperatorAccessPolicy {
        return $this->operatorPolicy;
    }

    public function isOperatorSessionRole(?string $role): bool {
        return $this->operatorPolicy->isAllowedSessionRole($role);
    }

    /**
     * @param array{0: string, 1: string}|null $credentials
     */
    public function operatorBasic(?array $credentials, GlobalBuildOperator $operator): bool {
        return isset($credentials) && $operator->verify($credentials[0], $credentials[1]);
    }

    /**
     * Tester účet platí jen při zapnutém testovacím režimu.
     *
     * @param array{0: string, 1: string}|null $credentials
     */
    public function testerBasic(?array $credentials, MailTesterAccount $tester, bool $testModeEnabled): bool {
        return $testModeEnabled && isset($credentials) && $tester->verify($credentials[0], $credentials[1]);
    }

    /**
     * Tester smí číst /authmail a schránky a označit zprávu za přečtenou.
     * Mazání, testovací e-mail a kampaně jsou jen pro operátora.
     */
    public function testerMay(string $method, string $path): bool {
        $method = strtoupper($method);
        $path = '/' . trim($path, '/');
        if (preg_match('#/authmail$#', $path) && $method === 'GET') {
            return true;
        }
        if (preg_match('#/authmail/schranky(?:/[^/]+(?:/[^/]+)?)?$#', $path) && $method === 'GET') {
            return true;
        }
        if (preg_match('#/authmail/schranka$#', $path) && $method === 'GET') {
            return true;
        }
        if (preg_match('#/authmail/schranka/[^/]+/html$#', $path) && $method === 'GET') {
            return true;
        }
        if (preg_match('#/authmail/schranka/[^/]+/priloha/[0-9]+$#', $path) && $method === 'GET') {
            return true;
        }
        if (preg_match('#/authmail/v1/schranky/[^/]+/[^/]+/precteno$#', $path) && $method === 'POST') {
            return true;
        }
        return false;
    }

    public function testerRealm(): string {
        return MailTesterAccount::BASIC_REALM;
    }

    public function operatorRealm(): string {
        return OperatorArea::authMail()->title;
    }

    public function basicCredentials(ServerRequestInterface $request): ?array {
        return $this->operatorPolicy->basicCredentials($request);
    }

    public function isSameOriginPost(ServerRequestInterface $request): bool {
        return $this->operatorPolicy->isSameOriginPost($request);
    }
}
