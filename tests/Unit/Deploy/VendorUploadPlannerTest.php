<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Config\DeployProfile;
use Deploy\Plan\EnvironmentKind;
use Deploy\Plan\FileManifest;
use Deploy\Plan\PathRules;
use Deploy\Plan\VendorLockStore;
use Deploy\Plan\VendorLockTarget;
use Deploy\Plan\VendorUploadPlanner;
use PHPUnit\Framework\TestCase;

final class VendorUploadPlannerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/deploy-vendor-lock-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach ([VendorLockStore::FILE_NAME, VendorLockStore::FILE_NAME . '.tmp', 'composer.lock'] as $name) {
            $path = $this->dir . '/' . $name;
            if (is_file($path)) {
                unlink($path);
            }
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testProductionAlwaysUploadsVendorEvenWhenHashMatches(): void
    {
        $store = new VendorLockStore($this->dir . '/' . VendorLockStore::FILE_NAME);
        $profile = $this->profile('najdisi-production', EnvironmentKind::Production, 'ftp.example', 21, 'prod.example');
        $hash = str_repeat('a', 64);
        $store->writeHash(VendorLockTarget::fromProfile($profile), $hash);

        $decision = (new VendorUploadPlanner($store))->decide($profile, $hash, false);

        $this->assertTrue($decision->uploadVendor());
        $this->assertFalse($decision->rememberHashAfterSuccess());
        $this->assertStringContainsString('produkční', $decision->reason());
    }

    public function testTestUploadsVendorWhenNoStoredHash(): void
    {
        $store = new VendorLockStore($this->dir . '/' . VendorLockStore::FILE_NAME);
        $decision = (new VendorUploadPlanner($store))->decide(
            $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org'),
            str_repeat('b', 64),
            false,
        );

        $this->assertTrue($decision->uploadVendor());
        $this->assertTrue($decision->rememberHashAfterSuccess());
        $this->assertStringContainsString('chybí uložený hash', $decision->reason());
    }

    public function testTestSkipsVendorWhenHashMatchesSameTarget(): void
    {
        $store = new VendorLockStore($this->dir . '/' . VendorLockStore::FILE_NAME);
        $profile = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org');
        $hash = str_repeat('c', 64);
        $planner = new VendorUploadPlanner($store);
        $planner->rememberSuccessfulUpload($profile, $hash);

        $decision = $planner->decide($profile, $hash, false);

        $this->assertFalse($decision->uploadVendor());
        $this->assertFalse($decision->rememberHashAfterSuccess());
        $this->assertStringContainsString('shoduje', $decision->reason());
    }

    public function testTestUploadsVendorWhenLockHashChanged(): void
    {
        $store = new VendorLockStore($this->dir . '/' . VendorLockStore::FILE_NAME);
        $profile = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org');
        $planner = new VendorUploadPlanner($store);
        $planner->rememberSuccessfulUpload($profile, str_repeat('d', 64));

        $decision = $planner->decide($profile, str_repeat('e', 64), false);

        $this->assertTrue($decision->uploadVendor());
        $this->assertStringContainsString('liší', $decision->reason());
    }

    public function testDifferentTargetDoesNotReuseHash(): void
    {
        $store = new VendorLockStore($this->dir . '/' . VendorLockStore::FILE_NAME);
        $planner = new VendorUploadPlanner($store);
        $hash = str_repeat('f', 64);
        $original = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org');
        $planner->rememberSuccessfulUpload($original, $hash);

        $otherRoot = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'jiny-root');
        $otherHost = $this->profile('najdisi-test', EnvironmentKind::Test, 'other.example', 21, 'revoluce.org');
        $otherPort = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 2121, 'revoluce.org');
        $otherProfile = $this->profile('grafia-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org');

        foreach ([$otherRoot, $otherHost, $otherPort, $otherProfile] as $profile) {
            $decision = $planner->decide($profile, $hash, false);
            $this->assertTrue($decision->uploadVendor(), $profile->id() . ' ' . $profile->remoteRoot());
            $this->assertStringContainsString('chybí uložený hash', $decision->reason());
        }
    }

    public function testForceVendorUploadsEvenWhenHashMatches(): void
    {
        $store = new VendorLockStore($this->dir . '/' . VendorLockStore::FILE_NAME);
        $profile = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org');
        $hash = str_repeat('1', 64);
        $planner = new VendorUploadPlanner($store);
        $planner->rememberSuccessfulUpload($profile, $hash);

        $decision = $planner->decide($profile, $hash, true);

        $this->assertTrue($decision->uploadVendor());
        $this->assertStringContainsString('--force-vendor', $decision->reason());
    }

    public function testCorruptStateMeansNoPreviousTransfer(): void
    {
        $path = $this->dir . '/' . VendorLockStore::FILE_NAME;
        file_put_contents($path, '{neni-json');
        $store = new VendorLockStore($path);
        $profile = $this->profile('najdisi-test', EnvironmentKind::Test, 'ftp.example', 21, 'revoluce.org');

        $decision = (new VendorUploadPlanner($store))->decide($profile, str_repeat('2', 64), false);

        $this->assertTrue($decision->uploadVendor());
        $this->assertNull($store->readHash(VendorLockTarget::fromProfile($profile)));
    }

    public function testProductionRememberDoesNotWriteState(): void
    {
        $path = $this->dir . '/' . VendorLockStore::FILE_NAME;
        $planner = new VendorUploadPlanner(new VendorLockStore($path));
        $profile = $this->profile('najdisi-production', EnvironmentKind::Production, 'ftp.example', 21, 'prod.example');

        $planner->rememberSuccessfulUpload($profile, str_repeat('3', 64));

        $this->assertFileDoesNotExist($path);
    }

    public function testSkipLeavesVendorInManifestButOutOfUploadEntries(): void
    {
        $manifest = new FileManifest([
            'app/ok.php' => '/tmp/ok.php',
            'vendor/autoload.php' => '/tmp/autoload.php',
            'vendor/pkg/Lib.php' => '/tmp/Lib.php',
        ]);

        $upload = VendorUploadPlanner::uploadEntries($manifest, false);

        $this->assertSame(['app/ok.php'], array_keys($upload));
        $this->assertTrue($manifest->containsRemote('vendor/autoload.php'));
        $this->assertSame(2, VendorUploadPlanner::vendorFileCount($manifest));
    }

    public function testSkipStillUploadsVendorHtaccess(): void
    {
        $manifest = new FileManifest([
            'vendor/.htaccess' => '/tmp/htaccess',
            'vendor/autoload.php' => '/tmp/autoload.php',
        ]);

        $this->assertSame(['vendor/.htaccess'], array_keys(VendorUploadPlanner::uploadEntries($manifest, false)));
    }

    public function testHashComposerLockReadsFile(): void
    {
        $root = $this->dir;
        file_put_contents($root . '/composer.lock', "{\"hash\":1}\n");
        $hash = VendorUploadPlanner::hashComposerLock($root);
        $this->assertSame(hash('sha256', "{\"hash\":1}\n"), $hash);
        unlink($root . '/composer.lock');
    }

    private function profile(
        string $id,
        EnvironmentKind $environment,
        string $host,
        int $port,
        string $remoteRoot,
    ): DeployProfile {
        return new DeployProfile(
            $id,
            'najdisi',
            $environment,
            $remoteRoot,
            'ftp',
            new PathRules(['app/', 'vendor/'], [], []),
            ['host' => $host, 'user' => 'u', 'password' => 'p', 'port' => $port],
        );
    }
}
