<?php

namespace Firewall\Middleware\OperatorAccess;

use Build\Service\Access\GlobalBuildOperator;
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
 * ADR 003 (docs/architektura/003-pristup-build.md): přístup k oblastem pro operátora – Build panel /build,
 * e-maily /authmail (#201). Oblast popisuje OperatorArea, pravidla OperatorAccessPolicy,
 * účet z konfigurace GlobalBuildOperator.
 *
 * - uživatel s rolí oblasti v session projde bez dalšího přihlášení (požadavek jde dál beze změny),
 * - jinak HTTPS nebo produkční server: HTTP Basic auth účtem z konfigurace (session se nemění),
 * - jinak (HTTP mimo produkci): přihlašovací formulář GET/POST /<segment>/login (nahradí uživatele v session),
 *   odhlášení POST /<segment>/logout,
 * - akce OperatorArea::forbiddenOnProduction na produkčním serveru 403.
 *
 * Nezávisí na stacku /web ani na auth DB – funguje i při čekajících migracích (MigrationDriftMiddleware) a na nové DB.
 */
class OperatorAccess extends AppMiddlewareAbstract implements MiddlewareInterface {

    private const FAILURE_DELAY_MICROSECONDS = 1000000;
    private OperatorAccessPolicy $policy;

    public function __construct(
        private readonly OperatorArea $area,
        ?OperatorAccessPolicy $policy = null,
        private ?GlobalBuildOperator $operator = null,
    ) {
        $this->policy = $policy ?? new OperatorAccessPolicy($area);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $policy = $this->policy;
        $operator = $this->operator ??= GlobalBuildOperator::fromConfiguration();
        $path = $request->getUri()->getPath();
        $base = $policy->basePath($path);

        $production = defined('PES_RUNNING_ON_PRODUCTION_HOST') && PES_RUNNING_ON_PRODUCTION_HOST;
        if ($production && $policy->isForbiddenOnProduction($path)) {
            return $this->text(403, $this->area->title . ': tato akce je na produkčním serveru zakázaná.');
        }

        if (!$policy->isSameOriginPost($request)) {
            return $this->text(403, 'Požadavek z jiného webu odmítnut.');
        }

        $security = $this->getApp()->getAppContainer()->get(StatusSecurityRepo::class)->get();
        $role = $security?->getLoginAggregate()?->getCredentials()?->getRoleFk();

        if ($policy->isAllowedSessionRole($role)) {
            if ($policy->isLogoutPath($path) && strtoupper($request->getMethod()) === 'POST') {
                $security->removeContext();
                return $this->redirect($base);
            }
            if ($policy->isLoginPath($path)) {
                return $this->redirect($base);
            }
            return $handler->handle($request);
        }

        if ($policy->mode((bool) $production, $policy->isHttps($request)) === OperatorAccessPolicy::MODE_BASIC) {
            return $this->basic($request, $handler, $policy, $operator);
        }
        return $this->form($request, $policy, $operator, $security, $path, $base);
    }

    /** B2: HTTP Basic auth – účet global_build_operator z konfigurace; do session se nezapisuje. */
    private function basic(ServerRequestInterface $request, RequestHandlerInterface $handler,
            OperatorAccessPolicy $policy, GlobalBuildOperator $operator): ResponseInterface {
        $credentials = $policy->basicCredentials($request);
        if (isset($credentials) && $operator->verify($credentials[0], $credentials[1])) {
            return $handler->handle($request);
        }
        if (isset($credentials)) {
            $this->failure($request, $credentials[0]);
        }
        $message = $this->area->title . ': ' . $this->operatorState($operator)
            . ' Přístup má také uživatel webu s rolí ' . $this->area->role . '.';
        return $this->text(401, $message)
            ->withHeader('WWW-Authenticate', 'Basic realm="' . $this->area->title . '", charset="UTF-8"');
    }

    /** B1: přihlašovací formulář – jen mimo produkci bez HTTPS; přihlášení nahradí uživatele v session. */
    private function form(ServerRequestInterface $request, OperatorAccessPolicy $policy, GlobalBuildOperator $operator,
            $security, string $path, string $base): ResponseInterface {
        if (!$policy->isLoginPath($path)) {
            return $this->redirect($base . '/login');
        }
        $error = null;
        if (strtoupper($request->getMethod()) === 'POST') {
            $body = (array) $request->getParsedBody();
            $login = (string) ($body['login'] ?? '');
            if ($operator->verify($login, (string) ($body['password'] ?? '')) && isset($security)) {
                $security->newContext($operator->loginAggregate());
                return $this->redirect($base);
            }
            $this->failure($request, $login);
            $error = 'Neplatné přihlášení.';
        }
        $current = $security?->getLoginAggregate()?->getLoginName();
        return $this->html(200, $this->loginPage($base . '/login', $error, $operator->isActive(), $this->operatorState($operator),
            $current !== null && $current !== '' ? (string) $current : null));
    }

    private function operatorState(GlobalBuildOperator $operator): string {
        if (!$operator->isConfigured()) {
            return 'Účet z konfigurace serveru není zapnutý (ConfigurationRoot.local.php, buildOperator).';
        }
        $until = $operator->validUntil();
        if ($until === null) {
            return "Účet z konfigurace serveru nemá platnost – doplňte 'valid' => 'hh:mm' (ConfigurationRoot.local.php, buildOperator).";
        }
        if ($operator->isExpired()) {
            return 'Platnost účtu z konfigurace serveru vypršela ' . date('j. n. Y H:i', $until)
                . ' – pro prodloužení soubor ConfigurationRoot.local.php znovu uložte / nahrajte.';
        }
        return 'Přihlaste se účtem z konfigurace serveru (platí do ' . date('j. n. Y H:i', $until) . ').';
    }

    private function failure(ServerRequestInterface $request, string $login): void {
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        error_log($this->area->title . ': neúspěšné přihlášení (' . mb_substr($login, 0, 50) . ') z ' . $ip);
        usleep(self::FAILURE_DELAY_MICROSECONDS);
    }

    private function loginPage(string $action, ?string $error, bool $active, string $state, ?string $currentUser): string {
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES);
        return '<!DOCTYPE html><html lang="cs"><head><meta charset="UTF-8"><title>' . $e($this->area->title) . ' – přihlášení</title></head>'
            . '<body style="font-family: sans-serif; margin: 2em;">'
            . '<h1>' . $e($this->area->title) . '</h1>'
            . '<p>Přihlášení účtem z konfigurace serveru (jen mimo produkci bez HTTPS). '
            . 'Uživatel webu s rolí ' . $e($this->area->role) . ' se přihlásí na webu.</p>'
            . ($currentUser !== null
                ? '<p><strong>Jste přihlášen jako ' . $e($currentUser) . ' bez role ' . $e($this->area->role)
                    . '. Přihlášením účtem z konfigurace se odhlásíte z webu.</strong></p>'
                : '')
            // #241: stav účtu vždy – aktivní s platností, jinak červeně proč přihlášení nepůjde
            . '<p' . ($active ? '' : ' style="color: #b00;"') . '>' . $e($state) . '</p>'
            . ($error !== null ? '<p style="color: #b00;">' . $e($error) . '</p>' : '')
            . '<form method="POST" action="' . $e($action) . '">'
            . '<p><label>Jméno <input name="login" autocomplete="username" required></label></p>'
            . '<p><label>Heslo <input name="password" type="password" autocomplete="current-password" required></label></p>'
            . '<p><button type="submit">Přihlásit</button></p>'
            . '</form></body></html>';
    }

    private function text(int $status, string $text): ResponseInterface {
        $body = (new BodyFactory())->createStream($text);
        $body->rewind();
        return (new Response($status, new Headers(), $body))->withHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function html(int $status, string $html): ResponseInterface {
        $body = (new BodyFactory())->createStream($html);
        $body->rewind();
        return (new Response($status, new Headers(), $body))->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    private function redirect(string $location): ResponseInterface {
        return (new Response(303, new Headers()))->withHeader('Location', $location);
    }
}
