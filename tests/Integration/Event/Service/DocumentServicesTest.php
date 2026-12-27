<?php
declare(strict_types=1);

namespace Test\Integration\Event\Service;

use Container\EventsModelContainerConfigurator;
use Events\Model\Dao\Document\DocumentTypeDao;
use Events\Model\Dao\Document\VisitorJobRequestDocumentDao;
use Events\Model\Dao\Document\VisitorProfileDocumentDao;
use Events\Model\Entity\VisitorJobRequest;
use Events\Model\Entity\VisitorProfile;
use Events\Model\Repository\DocumentRepo;
use Events\Service\Document\JobRequestDocumentService;
use Events\Service\Document\ProfileDocumentService;
use Events\Service\JobRequest\DocumentUpload;
use Pes\Container\Container;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use Test\AppRunner\AppRunner;
use Test\Integration\Event\Container\TestDbEventsContainerConfigurator;

/**
 * H2c (#332), H2d (#333), H2e (#336): dokumenty profilu s typem a dokumenty zájmu o pozici, volba „přikládat k zájmu“.
 * Vyžaduje testovací DB events s migracemi 20261223000001–20261223000005 a 20261227000001 (B 20261227000011–12 nevadí).
 */
final class DocumentServicesTest extends AppRunner {

    private const PREFIX = 'h2c-test-';

    private static Container $c;
    private static VisitorProfileDocumentDao $dao;
    private static string $visitor;
    private static int $companyId;
    private static int $jobId;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        self::$c = (new EventsModelContainerConfigurator())->configure((new TestDbEventsContainerConfigurator())->configure(new Container()));
        self::$dao = self::$c->get(VisitorProfileDocumentDao::class);
        self::cleanup();
        $version = self::$dao->row("SELECT version FROM company_version ORDER BY version DESC LIMIT 1")['version'];
        self::$dao->exec("INSERT INTO company (name, version_fk) VALUES (:n, :v)", ['n' => self::PREFIX . 'firma', 'v' => $version]);
        self::$companyId = self::$dao->lastId();
        self::$dao->exec("INSERT INTO job (company_id, published, pozadovane_vzdelani_stupen, nazev) VALUES (:c, 1, 1, :n)",
            ['c' => self::$companyId, 'n' => self::PREFIX . 'pozice']);
        self::$jobId = self::$dao->lastId();
        self::$visitor = self::PREFIX . uniqid();
        self::$dao->exec("INSERT INTO login (login_name) VALUES (:n)", ['n' => self::$visitor]);
        self::$dao->exec("INSERT INTO visitor_profile (login_login_name) VALUES (:n)", ['n' => self::$visitor]);
    }

    public static function tearDownAfterClass(): void {
        self::cleanup();
    }

    private static function cleanup(): void {
        $docs = self::$dao->rows("SELECT document_id AS id FROM visitor_profile_document WHERE visitor_profile_login_login_name LIKE :n
            UNION SELECT document_id FROM visitor_job_request_document WHERE visitor_job_request_login_login_name LIKE :m",
            ['n' => self::PREFIX . '%', 'm' => self::PREFIX . '%']);
        self::$dao->exec("DELETE FROM visitor_job_request WHERE login_login_name LIKE :n", ['n' => self::PREFIX . '%']);
        self::$dao->exec("DELETE FROM visitor_profile WHERE login_login_name LIKE :n", ['n' => self::PREFIX . '%']);
        foreach ($docs as $d) {
            self::$dao->exec("DELETE FROM document WHERE id = :id", ['id' => (int) $d['id']]);
        }
        self::$dao->exec("DELETE FROM company WHERE name LIKE :n", ['n' => self::PREFIX . '%']);
        self::$dao->exec("DELETE FROM login WHERE login_name LIKE :n", ['n' => self::PREFIX . '%']);
    }

    private function file(string $name, string $content = 'obsah', string $mime = 'application/pdf'): UploadedFileInterface {
        return new class($name, $content, $mime) implements UploadedFileInterface {
            public function __construct(private string $name, private string $content, private string $mime) {}
            public function getStream(): StreamInterface { throw new \LogicException(); }
            public function moveTo(string $targetPath): void { file_put_contents($targetPath, $this->content); }
            public function getSize(): ?int { return strlen($this->content); }
            public function getError(): int { return UPLOAD_ERR_OK; }
            public function getClientFilename(): ?string { return $this->name; }
            public function getClientMediaType(): ?string { return $this->mime; }
        };
    }

    private function services(): array {
        $repo = self::$c->get(DocumentRepo::class);
        $upload = new DocumentUpload(['.pdf', '.txt'], 1024);
        $profileDocs = new ProfileDocumentService(self::$dao, self::$c->get(DocumentTypeDao::class), $repo, $upload, 5);
        $jobDocs = new JobRequestDocumentService(self::$c->get(VisitorJobRequestDocumentDao::class), $profileDocs, $repo, $upload);
        return [$profileDocs, $jobDocs, $repo];
    }

    private function profile(): VisitorProfile {
        $p = new VisitorProfile();
        $p->setLoginLoginName(self::$visitor);
        return $p;
    }

    public function testProfileAndJobRequestDocuments(): void {
        [$profileDocs, $jobDocs, $repo] = $this->services();
        $profile = $this->profile();

        $this->assertNull($profileDocs->add($profile, 'cv', $this->file('cv1.pdf'), null));
        $this->assertNull($profileDocs->add($profile, 'cv', $this->file('cv2.pdf', 'nový'), null));   // max_count 1 → výměna
        $repo->flush();
        $rows = $profileDocs->list($profile);
        $this->assertCount(1, $rows);
        $this->assertSame('cv2.pdf', $rows[0]['filename']);

        $this->assertNull($profileDocs->add($profile, 'letter', $this->file('dopis.pdf'), null));
        $this->assertNull($profileDocs->add($profile, 'certificate', $this->file('cert.pdf'), ' <b>Řidičák</b> '));
        $this->assertNull($profileDocs->add($profile, 'reference', $this->file('ref.pdf'), null));
        $this->assertNull($profileDocs->add($profile, 'other', $this->file('jine.pdf'), null));
        $this->assertStringContainsString('Nejvýše 5', (string) $profileDocs->add($profile, 'other', $this->file('sesty.pdf'), null));
        $this->assertStringContainsString('nepovolený typ', (string) $profileDocs->add($profile, 'other', $this->file('x.exe'), null));
        $this->assertSame('Neznámý typ dokumentu.', $profileDocs->add($profile, 'nope', $this->file('x.pdf'), null));
        $rows = $profileDocs->list($profile);
        $this->assertCount(5, $rows);
        $cert = array_values(array_filter($rows, fn($r) => $r['type'] === 'certificate'))[0];
        $this->assertSame('Řidičák', $cert['label']);
        $this->assertTrue($profileDocs->ownsDocument(self::$visitor, $cert['id']));
        $this->assertFalse($profileDocs->ownsDocument('cizi', $cert['id']));
        $this->assertSame([1, 1, 0, 0, 0], array_map(fn($r) => (int) $r['job_request'], $rows), 'výchozí volba podle typu: životopis, dopis');

        // zájem o pozici: výchozí výběr = životopis a dopis, kopie, předáno firmě
        $jr = (new VisitorJobRequest())->setLoginLoginName(self::$visitor)->setJobId(self::$jobId);
        $default = $jobDocs->defaultSelection($profile);
        $this->assertCount(2, $default);
        $messages = [];
        $copies = $jobDocs->copyFromProfile($jr, $profile, $default, $messages);
        $this->assertCount(2, $copies);
        self::$dao->exec("INSERT INTO visitor_job_request (login_login_name, job_id) VALUES (:l, :j)",
            ['l' => self::$visitor, 'j' => self::$jobId]);
        $jobDocs->link($jr, $copies, true);
        $sent = $jobDocs->list($jr, true);
        $this->assertCount(2, $sent);
        $this->assertNotContains($sent[0]['id'], array_column($rows, 'id'), 'dokument zájmu je kopie');

        // doplnění certifikátu – neodeslaný, zástupce ho nevidí
        $this->assertSame([], $jobDocs->attachFromProfile($jr, $profile, [(int) $cert['id']], false));
        $this->assertCount(2, $jobDocs->list($jr, true));
        $unsent = $jobDocs->unsent($jr);
        $this->assertCount(1, $unsent);
        $this->assertFalse($jobDocs->ownsDocument(self::$visitor, self::$jobId, $unsent[0]['id'], true));
        $this->assertTrue($jobDocs->ownsDocument(self::$visitor, self::$jobId, $unsent[0]['id'], false));
        $this->assertCount(2, $jobDocs->attachable($jr, $profile), 'reference a jiný dokument');
        $this->assertCount(1, $jobDocs->documentsForMail($unsent));

        // smazání v profilu se zájmu netýká
        $this->assertTrue($profileDocs->remove($profile, (int) $cert['id']));
        $repo->flush();
        $this->assertCount(4, $profileDocs->list($profile));
        $this->assertCount(1, $jobDocs->unsent($jr));

        // odeslaný nejde odebrat, neodeslaný ano; po odeslání ho zástupce vidí
        $this->assertFalse($jobDocs->removeUnsent($jr, (int) $sent[0]['id']));
        $jobDocs->markSent($jr, [(int) $unsent[0]['id']]);
        $this->assertCount(3, $jobDocs->list($jr, true));
        $this->assertSame([], $jobDocs->unsent($jr));

        // H2e: volba „přikládat k zájmu“ – předvýběr a karta u stánku
        $reference = array_values(array_filter($profileDocs->list($profile), fn($r) => $r['type'] === 'reference'))[0];
        $this->assertTrue($profileDocs->setJobRequest($profile, (int) $reference['id'], true));
        $letter = array_values(array_filter($profileDocs->list($profile), fn($r) => $r['type'] === 'letter'))[0];
        $this->assertTrue($profileDocs->setJobRequest($profile, (int) $letter['id'], false));
        $this->assertFalse($profileDocs->setJobRequest($profile, 999999999, true), 'cizí dokument');
        $selected = $jobDocs->defaultSelection($profile);
        $this->assertContains((int) $reference['id'], $selected);
        $this->assertNotContains((int) $letter['id'], $selected);
        $this->assertCount(2, $profileDocs->listByLogin(self::$visitor, true), 'životopis a reference');
        $stand = self::$c->get(\Events\Service\Stand\StandContactService::class)->visitorProfile(self::$visitor);
        $this->assertSame(['Životopis', 'Reference, doporučení'], array_column($stand['documents'], 'label'), 'firma u stánku vidí jen označené');
    }


    public function testConsentEraseDeletesLinkedDocuments(): void {
        [$profileDocs, , $repo] = $this->services();
        $login = self::PREFIX . 'erase' . uniqid();
        self::$dao->exec("INSERT INTO login (login_name) VALUES (:n)", ['n' => $login]);
        self::$dao->exec("INSERT INTO visitor_profile (login_login_name) VALUES (:n)", ['n' => $login]);
        $p = new VisitorProfile();
        $p->setLoginLoginName($login);
        $this->assertNull($profileDocs->add($p, 'certificate', $this->file('cert.pdf', 'certifikat'), null));
        $docId = (int) $profileDocs->list($p)[0]['id'];
        $consent = new \Events\Service\Consent\VisitorConsentService(
                self::$c->get(\Events\Model\Dao\Consent\VisitorConsentEventDao::class), \Access\Consent\ConsentConfig::fromConfiguration());
        $export = $consent->exportData($login, 1000000);
        $this->assertSame(['cert.pdf'], array_column($export['documents'], 'name'), 'export obsahuje i další dokumenty');
        $counts = $consent->erase($login);
        $this->assertSame(1, $counts['dokumenty']);
        $this->assertNull(self::$dao->row("SELECT id FROM document WHERE id = :id", ['id' => $docId]));
    }
}
