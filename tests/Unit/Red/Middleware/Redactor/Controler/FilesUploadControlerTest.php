<?php

declare(strict_types=1);

namespace Test\Unit\Red\Middleware\Redactor\Controler;

use Auth\Model\Entity\LoginAggregateFullInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Red\Middleware\Redactor\Controler\FilesUploadControler;
use Red\Service\Asset\AssetServiceInterface;
use RuntimeException;
use Status\Model\Entity\PresentationInterface;
use Status\Model\Entity\SecurityInterface;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * Odpovědi TinyMCE image upload (success / 401 / 413 / chyba zápisu).
 */
final class FilesUploadControlerTest extends TestCase
{
    private StatusSecurityRepo $securityRepo;
    private StatusFlashRepo $flashRepo;
    private StatusPresentationRepo $presentationRepo;
    private AssetServiceInterface $assetService;
    private FilesUploadControler $controler;

    protected function setUp(): void
    {
        $this->securityRepo = $this->createStub(StatusSecurityRepo::class);
        $this->flashRepo = $this->createStub(StatusFlashRepo::class);
        $this->presentationRepo = $this->createStub(StatusPresentationRepo::class);
        $presentation = $this->createStub(PresentationInterface::class);
        $presentation->method('getLanguageCode')->willReturn('cs');
        $this->presentationRepo->method('getClone')->willReturn($presentation);
        $this->assetService = $this->createStub(AssetServiceInterface::class);
        $this->rebuildControler();
    }

    private function rebuildControler(): void
    {
        $this->controler = new FilesUploadControler(
            $this->securityRepo,
            $this->flashRepo,
            $this->presentationRepo,
            $this->assetService,
        );
    }

    /** @return AssetServiceInterface&\PHPUnit\Framework\MockObject\MockObject */
    private function expectAssetService(): AssetServiceInterface
    {
        $this->assetService = $this->createMock(AssetServiceInterface::class);
        $this->rebuildControler();
        return $this->assetService;
    }

    public function testImageUploadSuccessReturnsLocationJson(): void
    {
        $this->withLoggedInUser('editor');
        $this->expectAssetService()
            ->expects($this->once())
            ->method('storeAsset')
            ->willReturn('_files/najdisi/upload/red/foto.jpg');

        $response = $this->controler->imageUpload($this->requestWithFile('foto.jpg', 100));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($payload);
        $this->assertSame('_files/najdisi/upload/red/foto.jpg', $payload['location']);
    }

    public function testImageUploadUnauthorizedReturns401Json(): void
    {
        $security = $this->createStub(SecurityInterface::class);
        $security->method('getLoginAggregate')->willReturn(null);
        $this->securityRepo->method('get')->willReturn($security);

        $response = $this->controler->imageUpload($this->requestWithFile('foto.jpg', 100));

        $this->assertSame(401, $response->getStatusCode());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('error', $payload);
        $this->assertStringContainsString('přihláš', $payload['error']);
    }

    public function testImageUploadTooLargeReturns413Json(): void
    {
        $this->withLoggedInUser('editor');
        $this->expectAssetService()->expects($this->never())->method('storeAsset');

        $response = $this->controler->imageUpload(
            $this->requestWithFile('velky.jpg', (int) FilesUploadControler::IMAGE_MAX_FILE_SIZE + 1)
        );

        $this->assertSame(413, $response->getStatusCode());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('error', $payload);
        $this->assertStringContainsString('1 MB', $payload['error']);
    }

    public function testImageUploadWriteFailureReturns500Json(): void
    {
        $this->withLoggedInUser('editor');
        $this->expectAssetService()
            ->expects($this->once())
            ->method('storeAsset')
            ->willThrowException(new RuntimeException('Cannot create upload directory: _files/najdisi/upload/red/'));

        $response = $this->controler->imageUpload($this->requestWithFile('foto.jpg', 100));

        $this->assertSame(500, $response->getStatusCode());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('error', $payload);
        $this->assertStringContainsString('zapsat', $payload['error']);
        $this->assertStringContainsString('upload/red', $payload['error']);
    }

    public function testImageUploadUnexpectedErrorReturns500JsonNotHtml(): void
    {
        $this->withLoggedInUser('editor');
        $this->expectAssetService()
            ->expects($this->once())
            ->method('storeAsset')
            ->willThrowException(new \Error('simulated fatal'));

        $response = $this->controler->imageUpload($this->requestWithFile('foto.jpg', 100));

        $this->assertSame(500, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringNotContainsString('<html', strtolower($body));
        $payload = json_decode($body, true);
        $this->assertIsArray($payload);
        $this->assertSame('simulated fatal', $payload['error']);
    }

    private function withLoggedInUser(string $loginName): void
    {
        $login = $this->createStub(LoginAggregateFullInterface::class);
        $login->method('getLoginName')->willReturn($loginName);
        $security = $this->createStub(SecurityInterface::class);
        $security->method('getLoginAggregate')->willReturn($login);
        $this->securityRepo->method('get')->willReturn($security);
    }

    private function requestWithFile(string $filename, int $size): ServerRequestInterface
    {
        $file = $this->createStub(UploadedFileInterface::class);
        $file->method('getClientFilename')->willReturn($filename);
        $file->method('getSize')->willReturn($size);
        $file->method('getClientMediaType')->willReturn('image/jpeg');
        $file->method('getError')->willReturn(UPLOAD_ERR_OK);

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getUploadedFiles')->willReturn([
            FilesUploadControler::UPLOADED_KEY => $file,
        ]);
        $request->method('getParsedBody')->willReturn([
            'edited_item_id' => 'menu-item-1',
        ]);

        return $request;
    }
}
