<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Config\DeployProfile;
use Deploy\DeployRunner;
use Deploy\Exception\DeployConnectionException;
use Deploy\Exception\DeployTransportException;
use Deploy\Plan\DeployPlan;
use Deploy\Plan\EnvironmentKind;
use Deploy\Plan\FileManifest;
use Deploy\Plan\PathRules;
use Deploy\Plan\SyncDeleteMode;
use Deploy\Transport\TransportInterface;
use PHPUnit\Framework\TestCase;

final class DeployRunnerTest extends TestCase
{
    public function testDryRunWithoutSyncDoesNotTouchTransport(): void
    {
        $transport = new RecordingTransport();
        $plan = $this->plan(SyncDeleteMode::Off, dryRun: true, remote: []);
        $report = (new DeployRunner($transport))->run($plan);

        $this->assertSame('dry-run', $report->status());
        $this->assertFalse($transport->connected);
        $this->assertSame([], $transport->puts);
        $this->assertSame([], $transport->deletes);
    }

    public function testUploadWithoutSyncDelete(): void
    {
        $transport = new RecordingTransport();
        $plan = $this->plan(SyncDeleteMode::Off, dryRun: false, remote: ['app/orphan.php']);
        $report = (new DeployRunner($transport))->run($plan);

        $this->assertSame(['app/ok.php'], $transport->puts);
        $this->assertSame([], $transport->deletes);
        $this->assertSame('ok', $report->status());
    }

    public function testUploadEmitsProgress(): void
    {
        $transport = new RecordingTransport();
        $stream = fopen('php://memory', 'r+');
        self::assertNotFalse($stream);
        $progress = new \Deploy\Cli\ProgressOutput($stream, uploadEvery: 1);
        $plan = $this->plan(SyncDeleteMode::Off, dryRun: false, remote: []);
        $report = (new DeployRunner($transport, $progress))->run($plan);

        rewind($stream);
        $out = stream_get_contents($stream);
        fclose($stream);

        $this->assertSame('ok', $report->status());
        $this->assertStringContainsString('Připojeno.', (string) $out);
        $this->assertStringContainsString('Nahrávám 1 souborů…', (string) $out);
        $this->assertStringContainsString('Nahráno 1/1: app/ok.php', (string) $out);
    }

    public function testSyncDeleteDryRunListsButDoesNotDelete(): void
    {
        $transport = new RecordingTransport(['app/ok.php', 'app/orphan.php', 'app/Site/active-site.php']);
        $plan = $this->plan(SyncDeleteMode::DryRun, dryRun: false, remote: $transport->files);
        $report = (new DeployRunner($transport))->run($plan);

        $this->assertContains('app/orphan.php', $report->wouldDelete());
        $this->assertSame([], $transport->deletes);
        $this->assertContains('app/Site/active-site.php', $report->protectedSkipped());
    }

    public function testSyncDeleteExecuteRemovesOrphans(): void
    {
        $transport = new RecordingTransport(['app/ok.php', 'app/orphan.php']);
        $plan = $this->plan(SyncDeleteMode::Execute, dryRun: false, remote: $transport->files, confirmed: true);
        $report = (new DeployRunner($transport))->run($plan);

        $this->assertContains('app/orphan.php', $transport->deletes);
        $this->assertNotContains('app/ok.php', $transport->deletes);
        $this->assertSame('ok', $report->status());
    }

    public function testSkippedVendorIsNotUploadedAndNotOrphan(): void
    {
        $transport = new RecordingTransport(['app/ok.php', 'vendor/autoload.php', 'app/orphan.php']);
        $rules = new PathRules(['app/', 'vendor/'], [], []);
        $profile = new DeployProfile(
            'najdisi-test',
            'najdisi',
            EnvironmentKind::Test,
            'revoluce.org',
            'ftp',
            $rules,
            ['host' => 'x', 'user' => 'u', 'password' => 'p'],
        );
        $tmpApp = sys_get_temp_dir() . '/deploy-ok-' . bin2hex(random_bytes(2)) . '.php';
        $tmpVendor = sys_get_temp_dir() . '/deploy-vendor-' . bin2hex(random_bytes(2)) . '.php';
        file_put_contents($tmpApp, 'ok');
        file_put_contents($tmpVendor, 'vendor');
        $manifest = new FileManifest([
            'app/ok.php' => $tmpApp,
            'vendor/autoload.php' => $tmpVendor,
        ]);
        $plan = new DeployPlan(
            $profile,
            $manifest,
            false,
            SyncDeleteMode::Execute,
            true,
            false,
            'hash composer.lock se shoduje s minulým úspěšným přenosem na tento cíl',
        );

        $stream = fopen('php://memory', 'r+');
        self::assertNotFalse($stream);
        $progress = new \Deploy\Cli\ProgressOutput($stream, uploadEvery: 1);
        $report = (new DeployRunner($transport, $progress))->run($plan);
        rewind($stream);
        $out = (string) stream_get_contents($stream);
        fclose($stream);

        $this->assertSame(['app/ok.php'], $transport->puts);
        $this->assertNotContains('vendor/autoload.php', $transport->puts);
        $this->assertContains('app/orphan.php', $transport->deletes);
        $this->assertNotContains('vendor/autoload.php', $transport->deletes);
        $this->assertNotContains('vendor/autoload.php', $report->wouldDelete());
        $this->assertStringContainsString('Nahrávám 1 souborů…', $out);
        $this->assertStringContainsString('Přeskočeno', $report->render());
        $this->assertSame('ok', $report->status());
    }

    public function testProductionConfirmRequiredWithoutConfirm(): void
    {
        $transport = new RecordingTransport(['app/ok.php', 'app/orphan.php']);
        $plan = $this->plan(
            SyncDeleteMode::ConfirmRequired,
            dryRun: false,
            remote: $transport->files,
            confirmed: false,
            environment: EnvironmentKind::Production,
        );
        $report = (new DeployRunner($transport))->run($plan);

        $this->assertContains('app/orphan.php', $report->wouldDelete());
        $this->assertSame([], $transport->deletes);
        $this->assertSame('confirm-required', $report->status());
    }

    public function testUploadMissingOnServerIsReportedAsError(): void
    {
        $transport = new RecordingTransport();
        $transport->dropOnPut = ['src/.htaccess'];

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['src/.htaccess']));

        $this->assertSame('error', $report->status());
        $this->assertStringContainsString('Upload src/.htaccess: Soubor po nahrání na serveru chybí.', $report->render());
        $this->assertStringNotContainsString('↑ src/.htaccess', $report->render());
    }

    public function testUploadWithWrongSizeIsReportedAsError(): void
    {
        $transport = new RecordingTransport();
        $transport->truncateOnPut = ['migrations/.htaccess'];

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['migrations/.htaccess']));

        $this->assertSame('error', $report->status());
        $this->assertStringContainsString('nesouhlasí', $report->render());
        $this->assertStringNotContainsString('↑ migrations/.htaccess', $report->render());
    }

    public function testHtaccessRemovedLaterInRunIsReportedAsError(): void
    {
        $transport = new RecordingTransport();
        $transport->removeOnLaterPut = 'src/.htaccess';

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['src/.htaccess', 'src/a.php']));

        $this->assertSame('error', $report->status());
        $this->assertStringContainsString('Kontrola src/.htaccess na konci běhu', $report->render());
    }

    public function testUnsupportedFileSizeWarnsOnceAndSkipsVerification(): void
    {
        $transport = new RecordingTransport();
        $transport->sizeSupported = false;
        $transport->dropOnPut = ['src/.htaccess', 'src/a.php'];

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['src/.htaccess', 'src/a.php']));

        $this->assertSame('ok', $report->status());
        $this->assertCount(1, $report->warnings());
        $this->assertSame(1, $transport->supportProbes);
        $this->assertSame(0, $transport->sizeQueries);
        $this->assertStringContainsString('-- Upozornění --', $report->render());
        $this->assertStringContainsString('↑ src/.htaccess', $report->render());
    }

    public function testTransientVerificationFailureIsRetriedOnce(): void
    {
        $transport = new RecordingTransport();
        $transport->failNextSizeQueries = 1;

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, []));

        $this->assertSame('ok', $report->status());
        $this->assertSame(2, $transport->sizeQueries);
        $this->assertSame(1, $transport->reconnects);
    }

    public function testPersistentVerificationFailureIsRetriedOnFreshConnection(): void
    {
        $transport = new RecordingTransport();
        $transport->dropOnPut = ['app/ok.php'];

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, []));

        $this->assertSame('error', $report->status());
        $this->assertSame(['app/ok.php', 'app/ok.php'], $transport->puts);
        $this->assertSame(4, $transport->sizeQueries);
    }

    public function testBrokenConnectionIsRecoveredAndUploadRetried(): void
    {
        $transport = new RecordingTransport();
        $transport->breakOnPut = 'src/a.php';

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['src/.htaccess', 'src/a.php', 'src/b.php']));

        $this->assertSame('ok', $report->status());
        $this->assertSame(1, $transport->reconnects);
        $this->assertStringContainsString('↑ src/b.php', $report->render());
    }

    public function testRunStopsWhenReconnectFails(): void
    {
        $transport = new RecordingTransport();
        $transport->breakOnPut = 'src/a.php';
        $transport->reconnectFails = true;

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Execute, false, [], confirmed: true, paths: ['src/.htaccess', 'src/a.php', 'src/b.php']));

        $this->assertSame('error', $report->status());
        $this->assertNotContains('src/b.php', $transport->puts);
        $this->assertSame(0, $transport->listings);
        $this->assertStringContainsString('Spojení se nepodařilo obnovit', $report->render());
        $this->assertStringContainsString('nenahráno dalších 1 souborů', $report->render());
        $this->assertStringNotContainsString('chybí', $report->render());
    }

    public function testRunStopsAfterConsecutiveFailures(): void
    {
        $transport = new RecordingTransport();
        $transport->failingPuts = ['src/a.php', 'src/b.php', 'src/c.php', 'src/d.php'];

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['src/.htaccess', 'src/a.php', 'src/b.php', 'src/c.php', 'src/d.php']));

        $this->assertSame('error', $report->status());
        $this->assertNotContains('src/d.php', $transport->puts);
        $this->assertStringContainsString('Běh zastaven', $report->render());
    }

    public function testFinalCheckOnBrokenConnectionDoesNotReportMissingFile(): void
    {
        $transport = new RecordingTransport();
        $transport->breakAfterUploadOf = 'src/a.php';

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['src/.htaccess', 'src/a.php']));

        $this->assertSame('ok', $report->status());
        $this->assertSame(1, $transport->reconnects);
    }

    public function testFinalCheckReportsUnavailableConnectionOnce(): void
    {
        $transport = new RecordingTransport();
        $transport->breakAfterUploadOf = 'src/a.php';
        $transport->stayBroken = true;

        $report = (new DeployRunner($transport))->run($this->plan(SyncDeleteMode::Off, false, [], paths: ['.htaccess', 'src/.htaccess', 'src/a.php']));

        $this->assertSame('error', $report->status());
        $this->assertCount(1, $report->errors());
        $this->assertStringContainsString('nelze provést', $report->errors()[0]);
        $this->assertStringNotContainsString('chybí', $report->render());
    }

    /**
     * @param list<string> $remote
     * @param list<string> $paths
     */
    private function plan(
        SyncDeleteMode $mode,
        bool $dryRun,
        array $remote,
        bool $confirmed = false,
        EnvironmentKind $environment = EnvironmentKind::Test,
        array $paths = ['app/ok.php'],
    ): DeployPlan {
        unset($remote);
        $rules = new PathRules(['app/'], ['*.local.php'], ['app/Site/active-site.php']);
        $profile = new DeployProfile(
            'najdisi-test',
            'najdisi',
            $environment,
            'revoluce.org',
            'ftp',
            $rules,
            ['host' => 'x', 'user' => 'u', 'password' => 'p'],
        );
        $tmp = sys_get_temp_dir() . '/deploy-ok-' . bin2hex(random_bytes(2)) . '.php';
        file_put_contents($tmp, 'ok');
        $manifest = new FileManifest(array_fill_keys($paths, $tmp));

        return new DeployPlan($profile, $manifest, $dryRun, $mode, $confirmed);
    }

}

/**
 * @internal
 */
final class RecordingTransport implements TransportInterface
{
    /** @var list<string> */
    public array $puts = [];

    /** @var list<string> */
    public array $deletes = [];

    public bool $connected = false;

    /** @var array<string, int> */
    public array $sizes = [];

    /** @var list<string> */
    public array $dropOnPut = [];

    /** @var list<string> */
    public array $truncateOnPut = [];

    public ?string $removeOnLaterPut = null;

    public bool $sizeSupported = true;

    public int $supportProbes = 0;

    public int $sizeQueries = 0;

    public int $failNextSizeQueries = 0;

    public int $reconnects = 0;

    public bool $reconnectFails = false;

    public ?string $breakOnPut = null;

    public ?string $breakAfterUploadOf = null;

    public bool $stayBroken = false;

    public bool $broken = false;

    /** @var list<string> */
    public array $failingPuts = [];

    public int $listings = 0;

    /**
     * @param list<string> $files
     */
    public function __construct(public array $files = [])
    {
    }

    public function connect(): void
    {
        $this->connected = true;
    }

    public function disconnect(): void
    {
        $this->connected = false;
    }

    public function reconnect(): void
    {
        $this->reconnects++;
        if ($this->reconnectFails) {
            throw new DeployTransportException('server nedostupný');
        }
        if (!$this->stayBroken) {
            $this->broken = false;
        }
    }

    public function put(string $localAbsolutePath, string $remoteRelativePath): void
    {
        $this->puts[] = $remoteRelativePath;
        if ($this->breakOnPut === $remoteRelativePath) {
            $this->breakOnPut = null;
            $this->broken = true;
        }
        if ($this->broken || in_array($remoteRelativePath, $this->failingPuts, true)) {
            throw new DeployTransportException("FTP upload selhal: {$remoteRelativePath}");
        }
        if ($this->removeOnLaterPut !== null && $this->removeOnLaterPut !== $remoteRelativePath) {
            unset($this->sizes[$this->removeOnLaterPut]);
        }
        if (in_array($remoteRelativePath, $this->dropOnPut, true)) {
            return;
        }
        $size = (int) filesize($localAbsolutePath);
        $this->sizes[$remoteRelativePath] = in_array($remoteRelativePath, $this->truncateOnPut, true) ? $size - 1 : $size;
        if (!in_array($remoteRelativePath, $this->files, true)) {
            $this->files[] = $remoteRelativePath;
        }
    }

    public function mkdir(string $remoteRelativePath): void
    {
        if ($this->broken) {
            throw new DeployTransportException("FTP mkdir selhal: {$remoteRelativePath}");
        }
    }

    public function exists(string $remoteRelativePath): bool
    {
        return in_array($remoteRelativePath, $this->files, true);
    }

    public function fileSize(string $remoteRelativePath): ?int
    {
        $this->sizeQueries++;
        if ($this->broken) {
            throw new DeployConnectionException('FTP spojení neodpovídá.');
        }
        if ($this->breakAfterUploadOf === $remoteRelativePath) {
            $this->breakAfterUploadOf = null;
            $this->broken = true;
        }
        if ($this->failNextSizeQueries > 0) {
            $this->failNextSizeQueries--;

            return null;
        }

        return $this->sizes[$remoteRelativePath] ?? null;
    }

    public function supportsFileSize(string $probeRelativePath): bool
    {
        $this->supportProbes++;

        return $this->sizeSupported;
    }

    public function listFiles(string $remoteRelativePath = ''): array
    {
        $this->listings++;

        return $this->files;
    }

    public function delete(string $remoteRelativePath): void
    {
        $this->deletes[] = $remoteRelativePath;
        $this->files = array_values(array_filter(
            $this->files,
            static fn (string $f): bool => $f !== $remoteRelativePath
        ));
    }
}
