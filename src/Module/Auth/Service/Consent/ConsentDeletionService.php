<?php

namespace Auth\Service\Consent;

use Access\Consent\ConsentConfig;
use Auth\Model\Dao\Consent\ConsentDao;
use Auth\Service\AuthMailer;
use Pes\Mail\Assembly\StringAttachment;
use Psr\Http\Message\ServerRequestInterface;

/**
 * C1 (#263, bod 6): e-mail s údaji před smazáním a smazání údajů po lhůtě; rozeslání nových podmínek (bod 5, 7).
 *
 * Bez naplánované úlohy (Z2 cron) se spouští z administrace souhlasů (dávkově) a u jednotlivého návštěvníka při přihlášení
 * po lhůtě. Údaje events maže events (EventsConsentClient), údaje auth tato služba.
 */
class ConsentDeletionService {

    /** @var callable():\DateTimeImmutable */
    private $clock;

    public function __construct(
            private ConsentService $consents,
            private ConsentDao $dao,
            private EventsConsentClient $events,
            ?callable $clock = null) {
        $this->clock = $clock ?? fn() => new \DateTimeImmutable();
    }

    /**
     * Dávka: e-maily s údaji (termín do 24 h) a smazání po termínu.
     *
     * @return array{mailed: int, deleted: int, errors: list<string>}
     */
    public function processDue(ServerRequestInterface $request, AuthMailer $mailer, int $limit = 30): array {
        $ret = ['mailed' => 0, 'deleted' => 0, 'errors' => []];
        $now = ($this->clock)();
        foreach ($this->consents->deletionsDueBy($now->modify('+1 day'), true, $limit) as $d) {
            try {
                $this->mailData($request, $mailer, $d['login'], $d['due']);
                $ret['mailed']++;
            } catch (\Throwable $e) {
                $ret['errors'][] = $d['login'] . ': ' . $e->getMessage();
            }
        }
        foreach ($this->consents->deletionsDueBy($now, false, $limit) as $d) {
            try {
                $this->eraseNow($request, $mailer, $d['login']);
                $ret['deleted']++;
            } catch (\Throwable $e) {
                $ret['errors'][] = $d['login'] . ': ' . $e->getMessage();
            }
        }
        return $ret;
    }

    /** Smazání jednoho účtu po termínu (při přihlášení). Před smazáním e-mail s údaji, pokud ještě neodešel. */
    public function eraseIfDue(ServerRequestInterface $request, AuthMailer $mailer, string $login): bool {
        $pending = $this->consents->pendingDeletion($login);
        if ($pending === null || $pending['due'] > ($this->clock)()->format('Y-m-d H:i:s')) {
            return false;
        }
        $this->eraseNow($request, $mailer, $login);
        return true;
    }

    private function eraseNow(ServerRequestInterface $request, AuthMailer $mailer, string $login): void {
        $pending = $this->consents->pendingDeletion($login);
        if ($pending === null) {
            return;
        }
        if ($pending['data_mailed'] === null) {
            try {
                $this->mailData($request, $mailer, $login, $pending['due']);
            } catch (\Throwable $e) {
                // e-mail s údaji je služba navíc – smazání po termínu proběhne i bez něj
            }
        }
        $counts = $this->events->erase($request, $login);
        $counts += $this->eraseAuth($login);
        $this->events->state($request, $login, false, $this->consents->config()->version(ConsentConfig::VISITOR_DATA));
        $detail = implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($counts), $counts));
        $this->consents->markDone($login, $detail);
    }

    /** @return array<string, int> */
    private function eraseAuth(string $login): array {
        return $this->dao->transaction(fn() => [
            'osobní jméno' => $this->dao->exec("UPDATE login_profile SET display_name = NULL WHERE login_name_fk = :l", ['l' => $login]),
            'zdroj registrace' => $this->dao->exec("DELETE FROM registration_source WHERE login_name_fk = :l", ['l' => $login]),
        ]);
    }

    private function mailData(ServerRequestInterface $request, AuthMailer $mailer, string $login, string $due): void {
        $email = $this->emailOf($login);
        if ($email === null) {
            $this->consents->markDataMailed($login, 'bez e-mailu');
            return;
        }
        $config = $this->consents->config();
        $export = $this->events->export($request, $login, $config->dataMailMaxBytes());
        $d = ConsentConfig::DELETION_MAIL;
        $html = $config->text($d, 'dataText', ['due' => (new \DateTimeImmutable($due))->format('j. n. Y H:i')]);
        if ($export['profile']) {
            $html .= '<table style="border-collapse: collapse;">';
            foreach ($export['profile'] as $label => $value) {
                $html .= '<tr><td style="padding: 4px 8px; vertical-align: top;"><b>' . htmlspecialchars($label) . '</b></td><td style="padding: 4px 8px;">'
                    . nl2br(htmlspecialchars($value)) . '</td></tr>';
            }
            $html .= '</table>';
        } else {
            $html .= '<p>V profilu nemáte uložené žádné údaje.</p>';
        }
        if ($export['skipped']) {
            $html .= '<p>Tyto dokumenty se do e-mailu nevešly – stáhněte si je prosím z profilu do ' . htmlspecialchars((new \DateTimeImmutable($due))->format('j. n. Y H:i'))
                . ': ' . htmlspecialchars(implode(', ', $export['skipped'])) . '.</p>';
        }
        $attachments = [];
        foreach ($export['documents'] as $doc) {
            $attachments[] = (new StringAttachment())->setStringAttachment($doc['content'])->setAltText($doc['name']);
        }
        $mailer->sendConsentMail($email, $config->text($d, 'dataSubject'), $html, '', '', $attachments);
        $this->consents->markDataMailed($login, count($attachments) . ' příloh' . ($export['skipped'] ? ', ' . count($export['skipped']) . ' nevešlo' : ''));
    }

    /**
     * Rozeslání nových podmínek (bod 5) / žádost o souhlas u stávajících údajů (bod 7): návštěvníci bez souhlasu
     * s aktuální verzí, kteří e-mail s touto verzí ještě nedostali. U stávajících údajů naplánuje smazání k termínu.
     *
     * @param callable(string $login): string $buttonUrl odkaz na stránku souhlasu (jednorázové přihlášení)
     * @return array{sent: int, remaining: int, errors: list<string>}
     */
    public function mailNewTerms(AuthMailer $mailer, callable $buttonUrl, int $limit = 50): array {
        $visitors = array_map(fn($r) => (string) $r['login'], $this->dao->rows(
            "SELECT c.login_name_fk AS login FROM credentials c JOIN registration r ON r.login_name_fk = c.login_name_fk
             WHERE c.role_fk = :role AND r.email IS NOT NULL AND r.email <> '' ORDER BY c.login_name_fk",
            ['role' => ConsentConfig::SUBJECT_ROLE]));
        $todo = $this->consents->newTermsRecipients($visitors);
        $config = $this->consents->config();
        $deadline = $config->existingDataDeadline();
        $u = ConsentConfig::UPDATE_MAIL;
        $ret = ['sent' => 0, 'remaining' => 0, 'errors' => []];
        foreach (array_slice($todo, 0, $limit) as $login) {
            try {
                $email = $this->emailOf($login);
                if ($email === null) {
                    continue;
                }
                if ($deadline !== null && $deadline > ($this->clock)()) {
                    $this->consents->schedule($login, ConsentService::REASON_NO_CONSENT, $deadline);
                }
                $html = $config->text($u, 'intro') . $config->text(ConsentConfig::VISITOR_DATA, 'text')
                    . $config->text($u, 'outro', ['deadline' => $deadline ? $deadline->format('j. n. Y') : 'po uplynutí lhůty']);
                $mailer->sendConsentMail($email, $config->text($u, 'subject'), $html, $buttonUrl($login), $config->text($u, 'button'));
                $this->consents->event($login, $u, 'mail_sent');
                $ret['sent']++;
            } catch (\Throwable $e) {
                $ret['errors'][] = $login . ': ' . $e->getMessage();
            }
        }
        $ret['remaining'] = max(0, count($todo) - $limit);
        return $ret;
    }

    private function emailOf(string $login): ?string {
        $email = (string) ($this->dao->row("SELECT email FROM registration WHERE login_name_fk = :l", ['l' => $login])['email'] ?? '');
        return $email === '' ? null : $email;
    }
}
