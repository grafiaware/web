<?php
namespace Events\Service\Document;

use Events\Model\Dao\Document\VisitorJobRequestDocumentDao;
use Events\Model\Entity\DocumentInterface;
use Events\Model\Entity\VisitorJobRequestInterface;
use Events\Model\Entity\VisitorProfileInterface;
use Events\Model\Repository\DocumentRepoInterface;
use Events\Service\JobRequest\DocumentUpload;

/**
 * H2d (#333, docs/vp/zadani/H2d.md): dokumenty zájmu o pozici (visitor_job_request_document).
 *
 * Dokument zájmu je vždy kopie dokumentu z profilu – firma má to, co dostala, i když návštěvník soubor v profilu
 * vymění nebo smaže. sent = kdy byl dokument předán firmě; NULL = doplněno, zatím neodesláno (firma ho nevidí).
 * Životopis a dopis se do odebrání starých sloupců zapisují i do visitor_job_request.cv_document / letter_document.
 */
class JobRequestDocumentService {

    public function __construct(
        private VisitorJobRequestDocumentDao $dao,
        private ProfileDocumentService $profileDocuments,
        private DocumentRepoInterface $documentRepo,
        private DocumentUpload $upload,
    ) {
    }

    public function maxDocuments(): int {
        return $this->profileDocuments->maxDocuments();
    }

    /**
     * @return array<int, array<string, mixed>> id (document.id), type, type_title, label, filename, mimetype, size, sent
     */
    public function list(VisitorJobRequestInterface $jobRequest, bool $onlySent): array {
        $this->syncLegacy($jobRequest);
        return $this->dao->rows("SELECT d.id, l.document_type_code AS type, t.title AS type_title, l.label,
                d.document_filename AS filename, d.document_mimetype AS mimetype, LENGTH(d.content) AS size, l.sent, l.created
            FROM visitor_job_request_document l
            JOIN document d ON d.id = l.document_id
            JOIN document_type t ON t.code = l.document_type_code
            WHERE l.visitor_job_request_login_login_name = :login AND l.visitor_job_request_job_id = :job"
            . ($onlySent ? " AND l.sent IS NOT NULL" : "") . "
            ORDER BY (l.sent IS NULL), l.sent, t.sort, l.id",
            ['login' => (string) $jobRequest->getLoginLoginName(), 'job' => (int) $jobRequest->getJobId()]);
    }

    public function ownsDocument(string $login, $jobId, $documentId, bool $onlySent): bool {
        return null !== $this->dao->row("SELECT id FROM visitor_job_request_document
            WHERE visitor_job_request_login_login_name = :login AND visitor_job_request_job_id = :job AND document_id = :d"
            . ($onlySent ? " AND sent IS NOT NULL" : ""), ['login' => $login, 'job' => (int) $jobId, 'd' => (int) $documentId]);
    }

    /** Dokumenty profilu předvybrané při uložení zájmu (typy s job_request = 1: životopis, dopis). @return int[] */
    public function defaultSelection(VisitorProfileInterface $profile): array {
        $ids = [];
        foreach ($this->profileDocuments->list($profile) as $row) {
            if ((int) ($this->profileDocuments->type((string) $row['type'])['job_request'] ?? 0) === 1) {
                $ids[] = (int) $row['id'];
            }
        }
        return $ids;
    }

    /**
     * Dokumenty profilu, které u zájmu ještě nejsou (podle typu a jména souboru).
     *
     * @return array<int, array<string, mixed>> řádky ProfileDocumentService::list()
     */
    public function attachable(VisitorJobRequestInterface $jobRequest, VisitorProfileInterface $profile): array {
        $attached = [];
        foreach ($this->list($jobRequest, false) as $row) {
            $attached[$row['type'] . '|' . $row['filename']] = true;
        }
        return array_values(array_filter($this->profileDocuments->list($profile),
                fn($row) => !isset($attached[$row['type'] . '|' . $row['filename']])));
    }

    /**
     * Přiloží k uloženému zájmu kopie vybraných dokumentů z profilu. $sent = předáno firmě hned,
     * jinak doplněno k pozdějšímu odeslání.
     *
     * @param int[] $profileDocumentIds
     * @return string[] hlášky pro návštěvníka
     */
    public function attachFromProfile(VisitorJobRequestInterface $jobRequest, VisitorProfileInterface $profile,
            array $profileDocumentIds, bool $sent): array {
        $messages = [];
        $copies = $this->copyFromProfile($jobRequest, $profile, $profileDocumentIds, $messages);
        $this->link($jobRequest, $copies, $sent);
        return $messages;
    }

    /**
     * Krok 1 pro nový zájem (ještě není v DB): kopie vybraných dokumentů z profilu, životopis a dopis zapíše i do
     * starých sloupců zájmu. Vazby založí link() po uložení zájmu.
     *
     * @param int[] $profileDocumentIds
     * @param string[] $messages hlášky pro návštěvníka (doplní)
     * @return array<int, array{document_id: int, type: string, label: ?string}>
     */
    public function copyFromProfile(VisitorJobRequestInterface $jobRequest, VisitorProfileInterface $profile,
            array $profileDocumentIds, array &$messages): array {
        $wanted = array_map('intval', $profileDocumentIds);
        $existing = count($this->list($jobRequest, false));
        $copies = [];
        foreach ($this->attachable($jobRequest, $profile) as $row) {
            if (!in_array((int) $row['id'], $wanted, true)) {
                continue;
            }
            if ($existing >= $this->maxDocuments()) {
                $messages[] = "K zájmu o pozici lze přiložit nejvýše {$this->maxDocuments()} souborů. Soubor {$row['filename']} nepřiložen.";
                continue;
            }
            $source = $this->documentRepo->get((int) $row['id']);
            if (!isset($source)) {
                continue;
            }
            $copy = $this->upload->copy($source);
            $this->documentRepo->add($copy);   // autoincrement – uloží se hned a dostane id
            $copies[] = ['document_id' => (int) $copy->getId(), 'type' => (string) $row['type'], 'label' => $row['label']];
            $existing++;
            if ($row['type'] === ProfileDocumentService::TYPE_CV && !$jobRequest->getCvDocument()) {
                $jobRequest->setCvDocument($copy->getId());
            } elseif ($row['type'] === ProfileDocumentService::TYPE_LETTER && !$jobRequest->getLetterDocument()) {
                $jobRequest->setLetterDocument($copy->getId());
            }
        }
        return $copies;
    }

    /**
     * Krok 2: vazby kopií k zájmu (zájem už musí být v DB).
     *
     * @param array<int, array{document_id: int, type: string, label: ?string}> $copies
     */
    public function link(VisitorJobRequestInterface $jobRequest, array $copies, bool $sent): void {
        foreach ($copies as $copy) {   // IGNORE: vazbu k životopisu / dopisu mohl mezitím doplnit syncLegacy()
            $this->dao->exec("INSERT IGNORE INTO visitor_job_request_document (visitor_job_request_login_login_name, visitor_job_request_job_id,
                    document_id, document_type_code, label, sent)
                VALUES (:login, :job, :d, :t, :label, " . ($sent ? "NOW()" : "NULL") . ")",
                ['login' => (string) $jobRequest->getLoginLoginName(), 'job' => (int) $jobRequest->getJobId(),
                 'd' => $copy['document_id'], 't' => $copy['type'], 'label' => $copy['label']]);
        }
    }

    /** Smaže doplněný, dosud neodeslaný dokument. Odeslaný smazat nejde (firma ho má). */
    public function removeUnsent(VisitorJobRequestInterface $jobRequest, int $documentId): bool {
        $params = ['login' => (string) $jobRequest->getLoginLoginName(), 'job' => (int) $jobRequest->getJobId(), 'd' => $documentId];
        if (null === $this->dao->row("SELECT id FROM visitor_job_request_document WHERE visitor_job_request_login_login_name = :login
                AND visitor_job_request_job_id = :job AND document_id = :d AND sent IS NULL", $params)) {
            return false;
        }
        $this->dao->exec("DELETE FROM visitor_job_request_document WHERE document_id = :d", ['d' => $documentId]);
        $document = $this->documentRepo->get($documentId);
        if (isset($document)) {
            $this->documentRepo->remove($document);
        }
        return true;
    }

    /** @return array<int, array<string, mixed>> neodeslané dokumenty zájmu */
    public function unsent(VisitorJobRequestInterface $jobRequest): array {
        return array_values(array_filter($this->list($jobRequest, false), fn($row) => $row['sent'] === null));
    }

    /** Označí dokumenty jako předané firmě. @param int[] $documentIds */
    public function markSent(VisitorJobRequestInterface $jobRequest, array $documentIds): void {
        foreach ($documentIds as $id) {
            $this->dao->exec("UPDATE visitor_job_request_document SET sent = NOW()
                WHERE visitor_job_request_login_login_name = :login AND visitor_job_request_job_id = :job AND document_id = :d AND sent IS NULL",
                ['login' => (string) $jobRequest->getLoginLoginName(), 'job' => (int) $jobRequest->getJobId(), 'd' => (int) $id]);
        }
    }

    /**
     * Dokumenty pro přílohy e-mailu.
     *
     * @param array<int, array<string, mixed>> $rows řádky list()
     * @return array<int, array{label: string, document: DocumentInterface}>
     */
    public function documentsForMail(array $rows): array {
        $ret = [];
        foreach ($rows as $row) {
            $document = $this->documentRepo->get((int) $row['id']);
            if (isset($document) && (string) $document->getContent() !== '') {
                $ret[] = ['label' => trim($row['type_title'] . ($row['label'] ? ' (' . $row['label'] . ')' : '')), 'document' => $document];
            }
        }
        return $ret;
    }

    private function syncLegacy(VisitorJobRequestInterface $jobRequest): void {
        foreach ([ProfileDocumentService::TYPE_CV => $jobRequest->getCvDocument(), ProfileDocumentService::TYPE_LETTER => $jobRequest->getLetterDocument()] as $type => $id) {
            if ($id === null || $id === '') {
                continue;
            }
            $this->dao->exec("INSERT INTO visitor_job_request_document (visitor_job_request_login_login_name, visitor_job_request_job_id,
                    document_id, document_type_code, sent)
                SELECT r.login_login_name, r.job_id, d.id, :t, r.created FROM visitor_job_request r JOIN document d ON d.id = :d
                WHERE r.login_login_name = :login AND r.job_id = :job
                  AND NOT EXISTS (SELECT 1 FROM visitor_job_request_document x WHERE x.document_id = d.id)",
                ['t' => $type, 'd' => (int) $id, 'login' => (string) $jobRequest->getLoginLoginName(), 'job' => (int) $jobRequest->getJobId()]);
        }
    }
}
