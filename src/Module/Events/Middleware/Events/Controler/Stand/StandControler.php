<?php

namespace Events\Middleware\Events\Controler\Stand;

use Access\Consent\ConsentConfig;
use Access\Enum\RoleEnum;
use Application\Feature\FeatureFlags;
use Events\Middleware\Events\Controler\Lottery\LotteryControlerAbstract;
use Events\Service\Consent\VisitorConsentService;
use Events\Service\Lottery\AuthLookup;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\LotteryService;
use Events\Service\Scan\ScanConfig;
use Events\Service\Stand\StandContactService;
use Events\Service\Stand\StandMailer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * B3 (#259, docs/vp/zadani/B3.md): stánek vystavovatele – karta kontaktu, kontakty ze stánku, navštívené stánky.
 *
 * GET  /events/v1/stand/contact/:id        karta kontaktu (zástupci firmy karty)
 * POST /events/v1/stand/contact/:id        poznámka, hodnocení 0–1, pozice
 * POST /events/v1/stand/contact/:id/mail   kontakt, profil a životopis na e-mail zástupce (jen se souhlasem návštěvníka)
 * GET  /events/v1/stand/contacts           kontakty ze stánku firmy zástupce + pozice se značkami
 * POST /events/v1/stand/contacts/mail      CSV kontaktů na e-mail zástupce
 * GET  /events/v1/visitor/stands           návštěvník: navštívené stánky, pozice firem, zájem o pozici, losy za stánky
 */
class StandControler extends LotteryControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            LotteryService $lotteries,
            private StandContactService $stands,
            private StandMailer $mailer,
            private AuthLookup $authLookup,
            private VisitorConsentService $consents) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $lotteries);
    }

    ### zástupce ###

    public function contactPage(ServerRequestInterface $request, $id): ResponseInterface {
        $contact = $this->accessibleContact((int) $id);
        if ($contact === null) {
            return $this->deniedPage($request, 'Kartu kontaktu vidí jen zástupci firmy, u jejíhož stánku kontakt vznikl.');
        }
        return $this->page($request, 'Kontakt č. ' . $contact['number'], 'stand-contact.php', [
            'contact' => $contact,
            'label' => $this->contactLabel($contact),
            'visitor' => $this->visitorData($contact),
            'jobs' => $this->stands->companyJobs((int) $contact['company_id_fk']),
            'adminView' => $this->role() === RoleEnum::EVENTS_ADMINISTRATOR,   // odkaz zpět na přehled všech stánků
        ]);
    }

    public function contactSave(ServerRequestInterface $request, $id): ResponseInterface {
        $contact = $this->accessibleContact((int) $id);
        if ($contact === null) {
            return $this->deniedPage($request);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $rating = isset($body['rating']) && $body['rating'] !== '' ? (float) str_replace(',', '.', (string) $body['rating']) : null;
        if (empty($body['rated'])) {
            $rating = null;   // posuvník nebyl použit – hodnocení nezadáno
        }
        $this->stands->update((int) $id, (string) ($body['note'] ?? ''), $rating, (array) ($body['jobs'] ?? []), $this->loginName());
        $this->addFlashMessage('Kontakt uložen.', FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, 'events/v1/stand/contact/' . (int) $id);
    }

    public function contactMail(ServerRequestInterface $request, $id): ResponseInterface {
        $contact = $this->accessibleContact((int) $id);
        if ($contact === null) {
            return $this->deniedPage($request);
        }
        $visitor = $this->visitorData($contact);
        $email = $this->representativeEmail();
        if ($visitor === null || $email === null) {
            $this->addFlashMessage($email === null ? 'U vašeho účtu chybí e-mail.' : 'Údaje návštěvníka nejsou k dispozici (bez souhlasu).',
                FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, 'events/v1/stand/contact/' . (int) $id);
        }
        $files = [];
        foreach ($visitor['documents'] as $doc) {
            $d = $this->stands->document($doc['id']);
            if ($d !== null && $d['content'] !== '') {
                $files[] = ['name' => $doc['label'] . ' - ' . $d['name'], 'content' => $d['content']];
            }
        }
        $html = $this->contactHtml($contact, $visitor);
        $this->mailer->send($email, 'kontakt ze stánku č. ' . $contact['number'], $html, $files);
        $this->addFlashMessage("Kontakt odeslán na {$email}.", FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, 'events/v1/stand/contact/' . (int) $id);
    }

    public function contactsPage(ServerRequestInterface $request): ResponseInterface {
        $companyId = $this->representativeCompanyId();
        if ($companyId === null) {
            return $this->deniedPage($request, 'Kontakty ze stánku vidí zástupce firmy – nejdřív vyberte firmu, kterou zastupujete (profil firmy).');
        }
        $test = $this->isTestNow();
        $order = (string) $this->param($request, 'order', 'time');
        $contacts = $this->stands->listForCompany($companyId, $test, $order);
        foreach ($contacts as &$c) {
            $c['label'] = $this->contactLabel($c);
        }
        unset($c);
        return $this->page($request, 'Kontakty ze stánku', 'stand-contacts.php', [
            'contacts' => $contacts,
            'jobs' => $this->stands->companyJobs($companyId),
            'order' => $order,
            'test' => $test,
        ]);
    }

    /** GET events/v1/admin/stand-contacts – kontakty ze všech stánků, jen administrátor veletrhu. */
    public function adminContactsPage(ServerRequestInterface $request): ResponseInterface {
        if ($this->role() !== RoleEnum::EVENTS_ADMINISTRATOR) {
            return $this->deniedPage($request, 'Přehled kontaktů ze všech stánků je jen pro administrátora veletrhu.');
        }
        $test = $this->isTestNow();
        $order = (string) $this->param($request, 'order', 'time');
        $company = (string) $this->param($request, 'company', '');
        $companyId = ctype_digit($company) ? (int) $company : null;
        $contacts = $this->stands->listAll($test, $order, $companyId);
        foreach ($contacts as &$c) {
            $c['label'] = $this->contactLabel($c);
        }
        unset($c);
        return $this->page($request, 'Kontakty ze stánků', 'stand-contacts-admin.php', [
            'contacts' => $contacts,
            'companies' => $this->stands->companiesWithContacts($test),
            'companyId' => $companyId,
            'order' => $order,
            'test' => $test,
        ]);
    }

    public function contactsMail(ServerRequestInterface $request): ResponseInterface {
        $companyId = $this->representativeCompanyId();
        $email = $this->representativeEmail();
        if ($companyId === null || $email === null) {
            return $this->deniedPage($request);
        }
        $test = $this->isTestNow();
        $rows = [['čas', 'číslo kontaktu', 'jméno', 'e-mail', 'telefon', 'hodnocení', 'pozice', 'poznámka', 'zástupce']];
        foreach ($this->stands->listForCompany($companyId, $test) as $c) {
            $v = $this->visitorData($c);
            $rows[] = [
                (new \DateTimeImmutable((string) $c['created']))->format('j. n. Y H:i'),
                (string) $c['number'],
                $v['profile']['Jméno'] ?? '',
                $v['email'] ?? '',
                $v['profile']['Telefon'] ?? '',
                $c['rating'] !== null ? number_format((float) $c['rating'], 2, ',', '') : '',
                implode('; ', $c['jobNames']),
                (string) ($c['note'] ?? ''),
                (string) $c['created_by'],
            ];
        }
        $this->mailer->send($email, 'kontakty ze stánku' . ($test ? ' (zkušební)' : ''),
            '<p>V příloze je seznam kontaktů ze stánku vaší firmy (' . (count($rows) - 1) . '). Jméno, e-mail a telefon jsou uvedeny '
            . 'jen u návštěvníků, kteří dali souhlas se zpracováním údajů.</p>',
            [['name' => 'kontakty-ze-stanku.csv', 'content' => self::csv($rows)]]);
        $this->addFlashMessage("Seznam kontaktů odeslán na {$email}.", FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, 'events/v1/stand/contacts');
    }

    ### návštěvník ###

    public function visitorStands(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isVisitor()) {
            return $this->deniedPage($request, 'Navštívené stánky vidí přihlášený návštěvník.');
        }
        $login = $this->loginName();
        $stands = [];
        foreach ($this->stands->visitorStands($login) as $s) {
            $s['jobs'] = $this->stands->companyJobs($s['companyId'], $login, true);
            $stands[] = $s;
        }
        $security = $this->statusSecurityRepo->get();
        return $this->page($request, 'Navštívené stánky', 'stand-visitor.php', [
            'stands' => $stands,
            'mayUseData' => \Access\Consent\ConsentState::mayUsePersonalData($security),
            'profile' => $this->stands->visitorProfile($login)['profile'],
            'profileRaw' => $this->profileRow($login),
            'progress' => $this->stands->standTicketProgress($login, $this->isTestNow()),
        ]);
    }

    ### pomocné ###

    /** Karta, pokud je přihlášený zástupce zástupcem její firmy (nebo administrátor eventů). */
    private function accessibleContact(int $id): ?array {
        $contact = $this->stands->contact($id);
        if ($contact === null) {
            return null;
        }
        if ($this->role() === RoleEnum::EVENTS_ADMINISTRATOR) {
            return $contact;
        }
        if ($this->role() !== RoleEnum::REPRESENTATIVE || !$this->stands->isRepresentativeOf($this->loginName(), (int) $contact['company_id_fk'])) {
            return null;
        }
        return $contact;
    }

    /**
     * Údaje návštěvníka pro firmu – jen se zapnutým vp.souhlasy a platným souhlasem návštěvníka (C1); jinak null.
     *
     * @return array{profile: array<string, string>, documents: list<array{id: int, label: string, name: string}>, email: ?string}|null
     */
    private function visitorData(array $contact): ?array {
        $login = $contact['visitor_login'] ?? null;
        if ($login === null || $login === '' || !FeatureFlags::fromConfiguration()->isEnabled(ConsentConfig::FEATURE)
                || !$this->consents->dataVisibleToOthers((string) $login)) {
            return null;
        }
        return $this->stands->visitorProfile((string) $login) + ['email' => $this->authLookup->emailOf((string) $login)];
    }

    private function contactLabel(array $contact): string {
        if (!empty($contact['paper_number'])) {
            return LotteryPaperService::label((int) $contact['paper_number']);
        }
        $v = $this->visitorData($contact);
        return $v !== null && isset($v['profile']['Jméno']) ? $v['profile']['Jméno'] : 'Návštěvník č. ' . $contact['number'];
    }

    private function contactHtml(array $contact, array $visitor): string {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $html = '<p><b>' . $e($contact['company_name'] ?? '') . '</b> – kontakt č. ' . (int) $contact['number'] . ', '
            . $e((new \DateTimeImmutable((string) $contact['created']))->format('j. n. Y H:i')) . '</p><table>';
        $rows = $visitor['profile'] + ['E-mail' => (string) ($visitor['email'] ?? '')];
        if ($contact['rating'] !== null) {
            $rows['Hodnocení'] = number_format((float) $contact['rating'], 2, ',', '');
        }
        $jobNames = array_map(fn($j) => $j['name'], array_filter($this->stands->companyJobs((int) $contact['company_id_fk']),
            fn($j) => in_array($j['id'], $contact['jobIds'], true)));
        if ($jobNames) {
            $rows['Pozice'] = implode(', ', $jobNames);
        }
        if (!empty($contact['note'])) {
            $rows['Poznámka'] = (string) $contact['note'];
        }
        foreach ($rows as $label => $value) {
            if ($value !== '') {
                $html .= '<tr><td style="padding: 3px 8px; vertical-align: top;"><b>' . $e($label) . '</b></td><td style="padding: 3px 8px;">'
                    . nl2br($e($value)) . '</td></tr>';
            }
        }
        return $html . '</table>';
    }

    private function representativeCompanyId(): ?int {
        if ($this->role() !== RoleEnum::REPRESENTATIVE) {
            return null;
        }
        $id = $this->statusSecurityRepo->get()?->getRepresentativeActions()?->getRepresentative()?->getCompanyId();
        return $id === null ? null : (int) $id;
    }

    private function representativeEmail(): ?string {
        $email = (string) ($this->statusSecurityRepo->get()?->getLoginAggregate()?->getRegistration()?->getEmail() ?? '');
        return $email === '' ? null : $email;
    }

    private function isTestNow(): bool {
        return ScanConfig::fromConfiguration()->isTest(new \DateTimeImmutable());
    }

    private function profileRow(string $login): array {
        return $this->stands->visitorProfileRaw($login);
    }

    /** CSV se středníkem a BOM (Excel i LibreOffice otevřou česky). */
    public static function csv(array $rows): string {
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row, ';', '"', '');
        }
        rewind($out);
        return "\xEF\xBB\xBF" . stream_get_contents($out);
    }

    /** Nadpis v hlavičce stránek (místo „Losování“). */
    protected function section(): string {
        return 'Stánek';
    }
}
