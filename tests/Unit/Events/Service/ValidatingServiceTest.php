<?php
declare(strict_types=1);

namespace Test\Unit\Events\Service;

use Auth\Model\Entity\LoginAggregateFull;
use Events\Service\ConnectionException;
use Events\Service\LoginServiceInterface;
use Events\Service\ValidatingException;
use Events\Service\ValidatingService;
use Events\Service\LoginSync\LoginSyncConfig;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Entity\Flash;
use Status\Model\Entity\Security;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

final class ValidatingServiceTest extends TestCase
{
    public function testConnectionFailureKeepsSessionAndAddsEventsLogin(): void
    {
        $security = $this->securityWithUser('editor');
        $flash = new Flash();
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->once())->method('setAddUserNameToEventsLogin')->with('editor');
        $loginService->expects($this->never())->method('setDeleteUserNameFromEventsLogin');

        $service = $this->service($security, $flash, $loginService, new ConnectionException('Spojeni se nezdařilo.'));
        $service->validateUser($this->createStub(ServerRequestInterface::class));

        $this->assertTrue($security->hasValidSecurityContext());
        $this->assertSame('editor', $security->getLoginAggregate()->getLoginName());
        $this->assertFalse($security->isUserNameVerifiedWithinSession('editor'));
        $messages = $flash->getMessages();
        $this->assertCount(1, $messages);
        $this->assertSame(FlashSeverityEnum::WARNING, $messages[0]['severity']);
        $this->assertStringContainsString('Přihlášení zůstává', $messages[0]['message']);
    }

    public function testInvalidUserRemovesSessionAndMarksEventsLoginDeleted(): void
    {
        $security = $this->securityWithUser('editor');
        $flash = new Flash();
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->never())->method('setAddUserNameToEventsLogin');
        $loginService->expects($this->once())->method('setDeleteUserNameFromEventsLogin')->with('editor');

        $service = $this->service($security, $flash, $loginService, new ValidatingException('Uživatel není validní.'));
        $service->validateUser($this->createStub(ServerRequestInterface::class));

        $this->assertFalse($security->hasValidSecurityContext());
        $this->assertNull($security->getLoginAggregate());
        $this->assertSame([], $flash->getMessages());
    }

    public function testSuccessfulSyncAddsEventsLoginAndNotesTheAttempt(): void
    {
        $security = $this->securityWithUser('editor');
        $flash = new Flash();
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->once())->method('setAddUserNameToEventsLogin')->with('editor', 'visitor');
        $loginService->expects($this->never())->method('setDeleteUserNameFromEventsLogin');
        $loginService->expects($this->never())->method('synchronizeWithAuth');

        $service = $this->service($security, $flash, $loginService, null);
        $service->validateUser($this->createStub(ServerRequestInterface::class));

        $this->assertTrue($security->hasValidSecurityContext());
        $this->assertTrue($security->isUserNameVerifiedWithinSession('editor'));
        $this->assertSame([], $flash->getMessages());
    }

    public function testValidationOncePerIntervalAndOneWarningPerFailure(): void
    {
        $security = $this->securityWithUser('editor');
        $flash = new Flash();
        $loginService = $this->createStub(LoginServiceInterface::class);
        $calls = 0;
        $service = $this->countingService($security, $flash, $loginService, $calls, new ConnectionException('timeout'));
        $service->validateUser($this->createStub(ServerRequestInterface::class));
        $service->validateUser($this->createStub(ServerRequestInterface::class));
        $service->validateUser($this->createStub(ServerRequestInterface::class));
        $this->assertSame(1, $calls, 'v intervalu jen jeden pokus – výpadek auth nezdržuje každý požadavek');
        $this->assertCount(1, $flash->getMessages(), 'jedna hláška, ne série');

        $security->setInfo(LoginSyncConfig::INFO_LAST_VALIDATE, ['login' => 'editor', 'at' => time() - 61, 'role' => null, 'ok' => false]);
        $service->validateUser($this->createStub(ServerRequestInterface::class));
        $this->assertSame(2, $calls, 'po intervalu nový pokus');
    }

    public function testValidationCacheIsPerUser(): void
    {
        $security = $this->securityWithUser('editor');
        $security->setInfo(LoginSyncConfig::INFO_LAST_VALIDATE, ['login' => 'jiny', 'at' => time(), 'role' => 'visitor', 'ok' => true]);
        $calls = 0;
        $this->countingService($security, new Flash(), $this->createStub(LoginServiceInterface::class), $calls, null)
            ->validateUser($this->createStub(ServerRequestInterface::class));
        $this->assertSame(1, $calls, 'záznam jiného uživatele neplatí');
    }

    public function testFollowUpRequestOfPageDoesNotCallAuth(): void
    {
        $security = $this->securityWithUser('editor');   // v session ještě neověřeno – ani tak kaskáda auth nevolá
        $flash = new Flash();
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->never())->method('setAddUserNameToEventsLogin');
        $calls = 0;
        $service = $this->countingService($security, $flash, $loginService, $calls, new ConnectionException('timeout'));

        $cascade = $this->createStub(ServerRequestInterface::class);
        $cascade->method('getMethod')->willReturn('GET');
        $cascade->method('hasHeader')->willReturnCallback(fn($h) => $h === \Status\Session\SessionUnlockPolicy::CASCADE_HEADER);
        $service->validateUser($cascade);
        $service->validateUser($cascade);

        $this->assertSame(0, $calls, 'následné požadavky stránky auth nevolají');
        $this->assertNull($security->getInfo(\Events\Service\LoginSync\LoginSyncConfig::INFO_LAST_VALIDATE), 'do session nic nezapisuje (#284: je zavřená)');
        $this->assertSame([], $flash->getMessages());
        $this->assertTrue($security->hasValidSecurityContext());
    }

    private function countingService(Security $security, Flash $flash, LoginServiceInterface $loginService, int &$calls, ?\Throwable $failure): ValidatingService
    {
        $securityRepo = $this->createStub(StatusSecurityRepo::class);
        $securityRepo->method('get')->willReturn($security);
        $flashRepo = $this->createStub(StatusFlashRepo::class);
        $flashRepo->method('get')->willReturn($flash);
        $config = new LoginSyncConfig([], 60, null, 3, 60);
        return new class($securityRepo, $flashRepo, $this->createStub(StatusPresentationRepo::class), $loginService, $config, $calls, $failure) extends ValidatingService {
            public function __construct(StatusSecurityRepo $a, StatusFlashRepo $b, StatusPresentationRepo $c, LoginServiceInterface $d,
                    LoginSyncConfig $config, private int &$calls, private ?\Throwable $failure) {
                parent::__construct($a, $b, $c, $d, null, null, $config);
            }

            protected function validateUserByAuthServer(ServerRequestInterface $request, string $validatedUserName): ?string
            {
                $this->calls++;
                if ($this->failure !== null) {
                    throw $this->failure;
                }
                return 'visitor';
            }
        };
    }

    private function securityWithUser(string $loginName): Security
    {
        $login = new LoginAggregateFull();
        $login->setLoginName($loginName);
        $login->setPersisted();
        $security = new Security();
        $security->newContext($login);
        return $security;
    }

    private function service(Security $security, Flash $flash, LoginServiceInterface $loginService, ?\Throwable $failure): ValidatingService
    {
        $securityRepo = $this->createStub(StatusSecurityRepo::class);
        $securityRepo->method('get')->willReturn($security);
        $flashRepo = $this->createStub(StatusFlashRepo::class);
        $flashRepo->method('get')->willReturn($flash);
        $presentationRepo = $this->createStub(StatusPresentationRepo::class);

        return new class($securityRepo, $flashRepo, $presentationRepo, $loginService, $failure) extends ValidatingService {
            public function __construct(
                StatusSecurityRepo $statusSecurityRepo,
                StatusFlashRepo $statusFlashRepo,
                StatusPresentationRepo $statusPresentationRepo,
                LoginServiceInterface $loginService,
                private ?\Throwable $failure,
            ) {
                parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $loginService);
            }

            protected function validateUserByAuthServer(ServerRequestInterface $request, string $validatedUserName): ?string
            {
                if ($this->failure !== null) {
                    throw $this->failure;
                }
                return 'visitor';
            }
        };
    }

    // Z1b (#249): úplná synchronizace pro administrátora events, nejvýš jednou za interval

    public function testAdministratorSynchronizesOncePerInterval(): void
    {
        $security = $this->securityWithUser('spravce');
        $flash = new Flash();
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->once())->method('synchronizeWithAuth')->with(['spravce' => 'events_administrator', 'novy' => 'representative'])
            ->willReturn(['added' => 1, 'removed' => 0, 'roleChanged' => 0]);

        $service = $this->adminService($security, $flash, $loginService, ['spravce' => 'events_administrator', 'novy' => 'representative']);
        $service->validateUser($this->createStub(ServerRequestInterface::class));
        $service->validateUser($this->createStub(ServerRequestInterface::class));   // v intervalu – bez synchronizace

        $this->assertIsInt($security->getInfo(LoginSyncConfig::INFO_LAST_SYNC));
        $this->assertSame([], $flash->getMessages());
    }

    public function testAdministratorSynchronizesAgainAfterInterval(): void
    {
        $security = $this->securityWithUser('spravce');
        $security->setInfo(LoginSyncConfig::INFO_LAST_SYNC, time() - 61);
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->once())->method('synchronizeWithAuth')->willReturn(['added' => 0, 'removed' => 0, 'roleChanged' => 0]);

        $this->adminService($security, new Flash(), $loginService, [])->validateUser($this->createStub(ServerRequestInterface::class));
    }

    public function testAdministratorSyncFailureWarnsAndKeepsSession(): void
    {
        $security = $this->securityWithUser('spravce');
        $flash = new Flash();
        $loginService = $this->createMock(LoginServiceInterface::class);
        $loginService->expects($this->never())->method('synchronizeWithAuth');

        $this->adminService($security, $flash, $loginService, null)->validateUser($this->createStub(ServerRequestInterface::class));

        $this->assertTrue($security->hasValidSecurityContext());
        $messages = $flash->getMessages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('seznam účtů nemusí být aktuální', $messages[0]['message']);
    }

    /** @param array<string, ?string>|null $logins null = výpadek auth při synchronizaci */
    private function adminService(Security $security, Flash $flash, LoginServiceInterface $loginService, ?array $logins): ValidatingService
    {
        $securityRepo = $this->createStub(StatusSecurityRepo::class);
        $securityRepo->method('get')->willReturn($security);
        $flashRepo = $this->createStub(StatusFlashRepo::class);
        $flashRepo->method('get')->willReturn($flash);
        $config = new LoginSyncConfig(['events_administrator'], 60);

        return new class($securityRepo, $flashRepo, $this->createStub(StatusPresentationRepo::class), $loginService, $config, $logins) extends ValidatingService {
            public function __construct(
                StatusSecurityRepo $statusSecurityRepo,
                StatusFlashRepo $statusFlashRepo,
                StatusPresentationRepo $statusPresentationRepo,
                LoginServiceInterface $loginService,
                LoginSyncConfig $config,
                private ?array $logins,
            ) {
                parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $loginService, null, null, $config);
            }

            protected function validateUserByAuthServer(ServerRequestInterface $request, string $validatedUserName): ?string
            {
                return 'events_administrator';
            }

            protected function synchronizationLogins(ServerRequestInterface $request): array
            {
                if ($this->logins === null) {
                    throw new ConnectionException('synchro: spojení se nezdařilo');
                }
                return $this->logins;
            }
        };
    }
}
