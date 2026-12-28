<?php

namespace Firewall\Middleware\AuthMailAccess;

use Build\Service\Access\GlobalBuildOperator;
use Firewall\Middleware\OperatorAccess\OperatorAccess;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use Mail\TestMode\MailTestConfig;
use Mail\TestMode\MailTesterAccount;
use Pes\Application\Middleware\AppMiddlewareAbstract;
use Pes\Http\Factory\BodyFactory;
use Pes\Http\Headers;
use Pes\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * Přístup k /authmail.
 *
 * Testovací režim vypnutý: stejně jako dřív OperatorAccess (role build_operator, nebo účet global_build_operator).
 * Testovací režim zapnutý: operátor má plný přístup; společný účet testerů přes HTTP Basic
 * (jiný realm než operátor) smí číst schránky a označit zprávu za přečtenou.
 * Basic testera session webu nemění, takže jiná záložka může zůstat přihlášená.
 */
class AuthMailAccess extends AppMiddlewareAbstract implements MiddlewareInterface {

    public const ACCESS_ATTRIBUTE = 'authmail.access';
    private const FAILURE_DELAY_MICROSECONDS = 1000000;

    public function __construct(
        private readonly AuthMailAccessPolicy $policy = new AuthMailAccessPolicy(),
        private ?GlobalBuildOperator $operator = null,
        private ?MailTesterAccount $tester = null,
        private ?bool $testModeEnabled = null,
        private ?OperatorAccess $operatorAccess = null,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $testMode = $this->testModeEnabled ?? $this->readTestModeEnabled();
        if (!$testMode) {
            $access = $this->operatorAccess ?? new OperatorAccess(OperatorArea::authMail(), null, $this->operator);
            $access->setApp($this->getApp());
            if ($this->hasLogger()) {
                $access->setLogger($this->getLogger());
            }
            return $access->process($request, $handler);
        }

        if (!$this->policy->isSameOriginPost($request)) {
            return $this->text(403, 'Požadavek z jiného webu odmítnut.');
        }

        $security = $this->getApp()->getAppContainer()->get(StatusSecurityRepo::class)->get();
        $role = $security?->getLoginAggregate()?->getCredentials()?->getRoleFk();
        $path = $request->getUri()->getPath();
        $method = $request->getMethod();

        if ($this->policy->isOperatorSessionRole($role)) {
            $operatorPolicy = $this->policy->operatorPolicy();
            $base = $operatorPolicy->basePath($path);
            if ($operatorPolicy->isLogoutPath($path) && strtoupper($method) === 'POST') {
                $security->removeContext();
                return $this->redirect($base);
            }
            if ($operatorPolicy->isLoginPath($path)) {
                return $this->redirect($base);
            }
            return $handler->handle($request->withAttribute(self::ACCESS_ATTRIBUTE, AuthMailAccessPolicy::ACCESS_OPERATOR));
        }

        $credentials = $this->policy->basicCredentials($request);
        $operator = $this->operator ??= GlobalBuildOperator::fromConfiguration();
        if ($this->policy->operatorBasic($credentials, $operator)) {
            return $handler->handle($request->withAttribute(self::ACCESS_ATTRIBUTE, AuthMailAccessPolicy::ACCESS_OPERATOR));
        }

        $tester = $this->tester ??= MailTesterAccount::fromLocalFile();
        if ($this->policy->testerBasic($credentials, $tester, true)) {
            if (!$this->policy->testerMay($method, $path)) {
                return $this->text(403, 'Účet testera smí schránky jen číst a označit zprávu za přečtenou.');
            }
            return $handler->handle($request->withAttribute(self::ACCESS_ATTRIBUTE, AuthMailAccessPolicy::ACCESS_TESTER));
        }

        if (isset($credentials)) {
            $this->failure($request, $credentials[0]);
        }
        return $this->text(401, 'Schránky testovací pošty: přihlaste se účtem testera, nebo jako operátor (role build_operator / global_build_operator).')
            ->withHeader('WWW-Authenticate', 'Basic realm="' . $this->policy->testerRealm() . '", charset="UTF-8"');
    }

    private function readTestModeEnabled(): bool {
        try {
            return MailTestConfig::fromLocalFile()->isEnabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function failure(ServerRequestInterface $request, string $login): void {
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        error_log('Schránky testovací pošty: neúspěšné přihlášení (' . mb_substr($login, 0, 50) . ') z ' . $ip);
        usleep(self::FAILURE_DELAY_MICROSECONDS);
    }

    private function text(int $status, string $text): ResponseInterface {
        $body = (new BodyFactory())->createStream($text);
        $body->rewind();
        return (new Response($status, new Headers(), $body))->withHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function redirect(string $location): ResponseInterface {
        return (new Response(303, new Headers()))->withHeader('Location', $location);
    }
}
