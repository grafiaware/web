<?php
declare(strict_types=1);

namespace Test\Unit\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sendmail\Middleware\Sendmail\Campaign\CampaignConfig;
use Sendmail\Middleware\Sendmail\Campaign\CampaignProvider;
use Sendmail\Middleware\Sendmail\Campaign\CampaignProviderInterface;
use Sendmail\Middleware\Sendmail\Csv\CampaignData;
use Sendmail\Middleware\Sendmail\Csv\CsvData;
use Site\Common\ActiveSite;
use Site\ConfigurationCache;

/** Z16: data kampaní leží v neveřejné složce _sendmail/ v kořeni projektu. */
final class CampaignStorageTest extends TestCase
{
    private string $root;
    private string $cwd;

    protected function setUp(): void
    {
        if (!defined('PES_RUNNING_ON_PRODUCTION_HOST')) {
            define('PES_RUNNING_ON_PRODUCTION_HOST', false);
        }
        $this->cwd = (string) getcwd();
        $this->root = sys_get_temp_dir() . '/z16-sendmail-' . bin2hex(random_bytes(4));
        mkdir($this->root);
        chdir($this->root);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        ActiveSite::reset();
        ConfigurationCache::resetCache();
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    public static function sites(): array
    {
        return [
            'NajdiSi' => ['NajdiSi', 'najdisi'],
            'Grafia' => ['Grafia', 'grafia'],
            'OtevreneAteliery' => ['OtevreneAteliery', 'otevreneateliery'],
            'TydenZdravi' => ['TydenZdravi', 'tydenzdravi'],
        ];
    }

    #[DataProvider('sites')]
    public function testCampaignFilesLiveOutsideFiles(string $site, string $slug): void
    {
        ActiveSite::force($site);
        ConfigurationCache::resetCache();

        $config = $this->configData();

        $this->assertSame("_sendmail/$slug/VPV_ankety_2025/VPV_ankety.csv", $config['sourceCsvFilepath']);
        $this->assertSame("_sendmail/$slug/VPV_ankety_2025/VPV_ankety_validated.csv", $config['verifiedCsvFilepath']);
        $this->assertSame("_files/$slug/attachments/", ConfigurationCache::mail()['mail.attachments']);
    }

    public function testMovedCampaignFilesAreReadFromNewLocation(): void
    {
        ActiveSite::force('NajdiSi');
        ConfigurationCache::resetCache();
        mkdir('_sendmail/najdisi/VPV_ankety_2025', 0777, true);
        $header = iconv('UTF-8', 'Windows-1250', "Časová značka,E-mail:\n");
        file_put_contents('_sendmail/najdisi/VPV_ankety_2025/VPV_ankety.csv', $header . "1,a@example.test\n");

        $data = $this->configData();
        $config = (new CampaignConfig())
            ->setSourceCsvFilepath($data['sourceCsvFilepath'])
            ->setCsvFileRowIdCallback($data['csvFileRowIdCallback']);
        $rows = (new CampaignData(new CsvData()))->importSourceCsvFile($config);

        $this->assertSame('a@example.test', $rows[1]['E-mail:']);
        $this->assertSame("Require all denied\n", file_get_contents('_sendmail/najdisi/.htaccess'));
    }

    public function testParentDenyIsEnough(): void
    {
        mkdir('_sendmail/najdisi', 0777, true);
        file_put_contents('_sendmail/.htaccess', "Options -Indexes\nRequire all denied\n");

        CampaignProvider::denyWebAccess('_sendmail/najdisi/');

        $this->assertFileDoesNotExist('_sendmail/najdisi/.htaccess');
    }

    public function testFailsWhenDenyCannotBeWritten(): void
    {
        mkdir('_sendmail/najdisi/.htaccess', 0777, true);

        $this->expectException(RuntimeException::class);
        CampaignProvider::denyWebAccess('_sendmail/najdisi/');
    }

    /** @return array<string, mixed> */
    private function configData(): array
    {
        $method = new \ReflectionMethod(CampaignProvider::class, 'configData');
        return $method->invoke(new CampaignProvider(), CampaignProviderInterface::CAMPAIGN_ANKETY_2025);
    }
}
