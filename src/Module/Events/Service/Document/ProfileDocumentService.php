<?php
namespace Events\Service\Document;

use Events\Model\Dao\Document\DocumentTypeDao;
use Events\Model\Dao\Document\VisitorProfileDocumentDao;
use Events\Model\Entity\VisitorProfileInterface;
use Events\Model\Repository\DocumentRepoInterface;
use Events\Service\JobRequest\DocumentUpload;
use Psr\Http\Message\UploadedFileInterface;
use Site\ConfigurationCache;

/**
 * H2c (#332, docs/vp/zadani/H2c.md): dokumenty profilu návštěvníka s typem (visitor_profile_document).
 *
 * Obsah souboru je entita Document (DocumentRepo), vazba a typ jdou přes Dao (odchylka ADR 001).
 * Životopis a dopis se do odebrání starých sloupců zapisují i do visitor_profile.cv_document / letter_document;
 * vazby k nim, které chybí (soubor nahraný starým formulářem při vypnutém přepínači), doplní list().
 */
class ProfileDocumentService {

    public const DEFAULT_MAX_DOCUMENTS = 5;
    public const TYPE_CV = 'cv';
    public const TYPE_LETTER = 'letter';

    private ?array $types = null;

    public function __construct(
        private VisitorProfileDocumentDao $dao,
        private DocumentTypeDao $typeDao,
        private DocumentRepoInterface $documentRepo,
        private DocumentUpload $upload,
        private int $maxDocuments = self::DEFAULT_MAX_DOCUMENTS,
    ) {
    }

    public static function maxDocumentsFromConfiguration(): int {
        return max(1, (int) (ConfigurationCache::eventsUploads()['upload.events.maxdocuments'] ?? self::DEFAULT_MAX_DOCUMENTS));
    }

    public function maxDocuments(): int {
        return $this->maxDocuments;
    }

    /** @return array<string, array<string, mixed>> code => řádek document_type, seřazeno */
    public function types(): array {
        if ($this->types === null) {
            $this->types = [];
            foreach ($this->typeDao->rows("SELECT * FROM document_type ORDER BY sort, code") as $row) {
                $this->types[(string) $row['code']] = $row;
            }
        }
        return $this->types;
    }

    public function type(string $code): ?array {
        return $this->types()[$code] ?? null;
    }

    /**
     * Dokumenty profilu (id = document.id), seřazené podle typu. Doplní chybějící vazby k životopisu a dopisu.
     *
     * @return array<int, array<string, mixed>> id, link_id, type, type_title, label, filename, mimetype, size, created
     */
    public function list(VisitorProfileInterface $profile): array {
        $login = (string) $profile->getLoginLoginName();
        $this->syncLegacy($profile);
        return $this->dao->rows("SELECT d.id, l.id AS link_id, l.document_type_code AS type, t.title AS type_title, l.label,
                d.document_filename AS filename, d.document_mimetype AS mimetype, LENGTH(d.content) AS size, l.created
            FROM visitor_profile_document l
            JOIN document d ON d.id = l.document_id
            JOIN document_type t ON t.code = l.document_type_code
            WHERE l.visitor_profile_login_login_name = :login
            ORDER BY t.sort, l.sort, l.id", ['login' => $login]);
    }

    public function ownsDocument(string $login, $documentId): bool {
        return null !== $this->dao->row("SELECT id FROM visitor_profile_document
            WHERE visitor_profile_login_login_name = :login AND document_id = :d", ['login' => $login, 'd' => (int) $documentId]);
    }

    /**
     * Nahraje soubor typu $type. Typ s max_count 1 vymění dosavadní soubor.
     *
     * @return string|null chybová hláška, null = uloženo
     */
    public function add(VisitorProfileInterface $profile, string $type, UploadedFileInterface $file, ?string $label): ?string {
        $typeRow = $this->type($type);
        if ($typeRow === null) {
            return 'Neznámý typ dokumentu.';
        }
        $error = $this->upload->validate($file);
        if ($error !== null) {
            return $error;
        }
        $rows = $this->list($profile);
        $check = DocumentLimits::check(array_column($rows, 'type'), $type, (string) $typeRow['title'],
                $typeRow['max_count'] === null ? null : (int) $typeRow['max_count'], $this->maxDocuments);
        if ($check['action'] === DocumentLimits::DENY) {
            return $check['message'];
        }
        if ($check['action'] === DocumentLimits::REPLACE) {
            foreach ($rows as $row) {
                if ($row['type'] === $type) {
                    return $this->replace($profile, (int) $row['id'], $file);
                }
            }
        }
        $document = $this->upload->createDocument($file);
        $this->documentRepo->add($document);   // autoincrement – uloží se hned a dostane id
        $this->dao->exec("INSERT INTO visitor_profile_document (visitor_profile_login_login_name, document_id, document_type_code, label)
            VALUES (:login, :d, :t, :label)", ['login' => (string) $profile->getLoginLoginName(), 'd' => (int) $document->getId(),
            't' => $type, 'label' => self::cleanLabel($label)]);
        $this->setLegacyColumn($profile, $type, $document->getId());
        return null;
    }

    /** Vymění obsah souboru (typ a popis zůstávají). @return string|null chybová hláška */
    public function replace(VisitorProfileInterface $profile, int $documentId, UploadedFileInterface $file): ?string {
        if (!$this->ownsDocument((string) $profile->getLoginLoginName(), $documentId)) {
            return 'Soubor nenalezen.';
        }
        $error = $this->upload->validate($file);
        if ($error !== null) {
            return $error;
        }
        $document = $this->documentRepo->get($documentId);
        if (!isset($document)) {
            return 'Soubor nenalezen.';
        }
        $this->upload->fill($document, $file);   // uloží se při flush
        return null;
    }

    /** Smaže soubor z profilu (vazba zmizí s ním). Zájmů o pozici se netýká – mají kopie. */
    public function remove(VisitorProfileInterface $profile, int $documentId): bool {
        $login = (string) $profile->getLoginLoginName();
        $row = $this->dao->row("SELECT document_type_code AS type FROM visitor_profile_document
            WHERE visitor_profile_login_login_name = :login AND document_id = :d", ['login' => $login, 'd' => $documentId]);
        if ($row === null) {
            return false;
        }
        $this->dao->exec("DELETE FROM visitor_profile_document WHERE document_id = :d", ['d' => $documentId]);
        if ((string) $profile->getCvDocument() === (string) $documentId) {
            $profile->setCvDocument(null);   // jinak by flush profilu zapsal staré id
        }
        if ((string) $profile->getLetterDocument() === (string) $documentId) {
            $profile->setLetterDocument(null);
        }
        $document = $this->documentRepo->get($documentId);
        if (isset($document)) {
            $this->documentRepo->remove($document);
        }
        return true;
    }

    public static function cleanLabel(?string $label): ?string {
        $label = trim(strip_tags((string) $label));
        return $label === '' ? null : mb_substr($label, 0, 200);
    }

    private function setLegacyColumn(VisitorProfileInterface $profile, string $type, $documentId): void {
        if ($type === self::TYPE_CV) {
            $profile->setCvDocument($documentId);
        } elseif ($type === self::TYPE_LETTER) {
            $profile->setLetterDocument($documentId);
        }
    }

    private function syncLegacy(VisitorProfileInterface $profile): void {
        foreach ([self::TYPE_CV => $profile->getCvDocument(), self::TYPE_LETTER => $profile->getLetterDocument()] as $type => $id) {
            if ($id === null || $id === '') {
                continue;
            }
            $this->dao->exec("INSERT INTO visitor_profile_document (visitor_profile_login_login_name, document_id, document_type_code)
                SELECT :login, d.id, :t FROM document d
                WHERE d.id = :d AND NOT EXISTS (SELECT 1 FROM visitor_profile_document x WHERE x.document_id = d.id)",
                ['login' => (string) $profile->getLoginLoginName(), 't' => $type, 'd' => (int) $id]);
        }
    }
}
