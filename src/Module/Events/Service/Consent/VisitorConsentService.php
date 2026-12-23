<?php

namespace Events\Service\Consent;

use Access\Consent\ConsentConfig;
use Events\Model\Dao\Consent\VisitorConsentEventDao;

/**
 * C1 (#263, docs/vp/zadani/C1.md): souhlasy v events.
 *
 * - Krok 2: aktivní odeslání údajů zaměstnavateli (zájem o pozici, sken na stánku) – záznam `sent` s cílem.
 * - Zrcadlo kroku 1: auth po udělení / odvolání pošle stav (EventsConsentControler) – `granted` / `revoked`; podle
 *   něj events skryje údaje návštěvníka před firmami a poradci během lhůty před smazáním.
 */
class VisitorConsentService {

    public function __construct(private VisitorConsentEventDao $dao, private ConsentConfig $config) {
    }

    public function recordSent(string $loginName, string $purpose, ?int $jobId, ?int $companyId): void {
        $this->insert($loginName, $purpose, 'sent', $jobId, $companyId);
    }

    /** Zrcadlo stavu kroku 1 z auth. */
    public function mirror(string $loginName, bool $granted, string $version): void {
        $this->dao->exec("INSERT INTO visitor_consent_event (login_login_name_fk, purpose, version, action, created)
            VALUES (:l, :p, :v, :a, NOW())", ['l' => $loginName, 'p' => ConsentConfig::VISITOR_DATA,
            'v' => mb_substr($version, 0, 30), 'a' => $granted ? 'granted' : 'revoked']);
    }

    /**
     * Smějí firmy a poradci vidět údaje návštěvníka? Jen s platným souhlasem kroku 1 s aktuální verzí (zrcadlo z auth).
     * Bez zrcadla (souhlas nikdy neudělen – i údaje z doby před C1), po odvolání nebo u starší verze podmínek – ne.
     * Volat jen se zapnutým `vp.souhlasy` (bez něj platí chování před C1).
     */
    public function dataVisibleToOthers(string $loginName): bool {
        $last = $this->dao->row("SELECT action, version FROM visitor_consent_event WHERE login_login_name_fk = :l AND purpose = :p
            AND action IN ('granted', 'revoked') ORDER BY id DESC LIMIT 1", ['l' => $loginName, 'p' => ConsentConfig::VISITOR_DATA]);
        return $last !== null && $last['action'] === 'granted'
            && (string) $last['version'] === $this->config->version(ConsentConfig::VISITOR_DATA);
    }

    /** @return list<array<string, mixed>> */
    public function sentTo(string $loginName): array {
        return $this->dao->rows("SELECT purpose, job_id_fk, company_id_fk, created FROM visitor_consent_event
            WHERE login_login_name_fk = :l AND action = 'sent' ORDER BY created", ['l' => $loginName]);
    }

    /**
     * Údaje návštěvníka pro e-mail před smazáním: profil jako text a dokumenty profilu (do limitu velikosti).
     *
     * @return array{profile: array<string, string>, documents: list<array{name: string, mime: string, content: string}>,
     *   skipped: list<string>}
     */
    public function exportData(string $loginName, int $maxBytes): array {
        $p = $this->dao->row("SELECT prefix, name, surname, postfix, phone, cv_education_text, cv_skills_text, cv_document, letter_document
            FROM visitor_profile WHERE login_login_name = :l", ['l' => $loginName]);
        $profile = [];
        $documents = [];
        $skipped = [];
        if ($p !== null) {
            $labels = ['prefix' => 'Titul před jménem', 'name' => 'Jméno', 'surname' => 'Příjmení', 'postfix' => 'Titul za jménem',
                'phone' => 'Telefon', 'cv_education_text' => 'Vzdělání', 'cv_skills_text' => 'Dovednosti'];
            foreach ($labels as $col => $label) {
                if ((string) ($p[$col] ?? '') !== '') {
                    $profile[$label] = (string) $p[$col];
                }
            }
            $total = 0;
            foreach (['cv_document' => 'Životopis', 'letter_document' => 'Motivační dopis'] as $col => $label) {
                if (empty($p[$col])) {
                    continue;
                }
                $d = $this->dao->row("SELECT content, document_filename, document_mimetype FROM document WHERE id = :id", ['id' => (int) $p[$col]]);
                if ($d === null) {
                    continue;
                }
                $name = (string) ($d['document_filename'] ?: $label);
                $size = strlen((string) $d['content']);
                if ($total + $size > $maxBytes) {
                    $skipped[] = "$label – $name";
                    continue;
                }
                $total += $size;
                $documents[] = ['name' => $name, 'mime' => (string) ($d['document_mimetype'] ?: 'application/octet-stream'),
                    'content' => (string) $d['content']];
            }
        }
        // H2c: další dokumenty profilu (certifikát, reference…) – životopis a dopis jsou výše
        $exported = array_filter([(int) ($p['cv_document'] ?? 0), (int) ($p['letter_document'] ?? 0)]);
        foreach ($this->linkedProfileDocuments($loginName) as $d) {
            if (in_array((int) $d['id'], $exported, true)) {
                continue;
            }
            $name = (string) ($d['document_filename'] ?: $d['title']);
            $size = strlen((string) $d['content']);
            if (($total ?? 0) + $size > $maxBytes) {
                $skipped[] = $d['title'] . " – $name";
                continue;
            }
            $total = ($total ?? 0) + $size;
            $documents[] = ['name' => $name, 'mime' => (string) ($d['document_mimetype'] ?: 'application/octet-stream'),
                'content' => (string) $d['content']];
        }
        return ['profile' => $profile, 'documents' => $documents, 'skipped' => $skipped];
    }

    /**
     * H2c, H2d: dokumenty z vazebních tabulek (profil, zájmy o pozici). Před migrací tabulky nejsou – pak nic.
     *
     * @return int[]
     */
    private function linkedDocumentIds(string $loginName): array {
        $ids = [];
        foreach (["SELECT document_id AS id FROM visitor_profile_document WHERE visitor_profile_login_login_name = :l",
                  "SELECT document_id AS id FROM visitor_job_request_document WHERE visitor_job_request_login_login_name = :l"] as $sql) {
            try {
                foreach ($this->dao->rows($sql, ['l' => $loginName]) as $r) {
                    $ids[] = (int) $r['id'];
                }
            } catch (\Throwable $e) {
                // tabulka ještě neexistuje (migrace H2c/H2d neproběhla)
            }
        }
        return $ids;
    }

    /** @return array<int, array<string, mixed>> */
    private function linkedProfileDocuments(string $loginName): array {
        try {
            return $this->dao->rows("SELECT d.id, d.content, d.document_filename, d.document_mimetype, t.title
                FROM visitor_profile_document l JOIN document d ON d.id = l.document_id
                JOIN document_type t ON t.code = l.document_type_code
                WHERE l.visitor_profile_login_login_name = :l ORDER BY t.sort, l.id", ['l' => $loginName]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Smazání osobních údajů po ztrátě souhlasu (C1 bod 6): profil, dokumenty profilu, zájmy o pozici s kopiemi dokumentů,
     * odpovědi ankety losování. Kroky z aplikace (skeny, přihlášky na akce, účast v losování) zůstávají (rozhodnutí 10. 12.).
     *
     * @return array<string, int> počty smazaných položek
     */
    public function erase(string $loginName): array {
        return $this->dao->transaction(function () use ($loginName) {
            $docIds = [];
            foreach ($this->dao->rows("SELECT cv_document, letter_document FROM visitor_profile WHERE login_login_name = :l
                    UNION ALL SELECT cv_document, letter_document FROM visitor_job_request WHERE login_login_name = :l2",
                    ['l' => $loginName, 'l2' => $loginName]) as $r) {
                foreach (['cv_document', 'letter_document'] as $c) {
                    if (!empty($r[$c])) {
                        $docIds[(int) $r[$c]] = true;
                    }
                }
            }
            foreach ($this->linkedDocumentIds($loginName) as $id) {   // H2c, H2d: další dokumenty profilu a zájmů
                $docIds[$id] = true;
            }
            $counts = [
                'zájmy o pozici' => $this->dao->exec("DELETE FROM visitor_job_request WHERE login_login_name = :l", ['l' => $loginName]),
                'profil' => $this->dao->exec("DELETE FROM visitor_profile WHERE login_login_name = :l", ['l' => $loginName]),
                'odpovědi ankety' => $this->dao->exec("DELETE FROM lottery_answer WHERE login_login_name_fk = :l", ['l' => $loginName]),
                // B3: kontakt na stánku zůstane anonymně (číslo, hodnocení, pozice), poznámka zástupce se smaže
                'kontakty na stánku' => $this->dao->exec("UPDATE stand_contact SET visitor_login = NULL, note = NULL WHERE visitor_login = :l", ['l' => $loginName]),
                'dokumenty' => 0,
            ];
            foreach (array_keys($docIds) as $id) {
                $counts['dokumenty'] += $this->dao->exec("DELETE FROM document WHERE id = :id", ['id' => $id]);
            }
            return $counts;
        });
    }

    private function insert(string $loginName, string $purpose, string $action, ?int $jobId, ?int $companyId): void {
        $this->dao->exec("INSERT INTO visitor_consent_event (login_login_name_fk, purpose, version, action, job_id_fk, company_id_fk, created)
            VALUES (:l, :p, :v, :a, :j, :c, NOW())", ['l' => $loginName, 'p' => $purpose,
            'v' => $this->config->version($purpose) !== '' ? $this->config->version($purpose) : $this->config->version(ConsentConfig::VISITOR_DATA),
            'a' => $action, 'j' => $jobId, 'c' => $companyId]);
    }
}
