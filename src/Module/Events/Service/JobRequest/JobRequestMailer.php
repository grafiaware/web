<?php

namespace Events\Service\JobRequest;

use Events\Model\Entity\JobInterface;
use Events\Model\Entity\VisitorJobRequestInterface;
use Events\Model\Repository\DocumentRepoInterface;
use Mail\MailSettings;
use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\StringAttachment;
use Pes\Mail\MailInterface;

/**
 * Zájem o pozici – e-maily:
 * - zástupci firmy: údaje zájemce + přílohy (životopis, motivační dopis) – při odeslání zájmu (#173)
 *   a na vyžádání zástupce „odeslat na svůj e-mail“ (#172),
 * - návštěvníkovi: potvrzení odeslání zájmu (#173).
 * Adresy jsou z registrace (auth `registration.email`), odesílatel z MailSettings ('info').
 */
class JobRequestMailer {

    private const MESSAGES = __DIR__ . '/../../Middleware/Events/Controler/Messages/';
    private const SUBJECT_PREFIX = 'Veletrh práce a vzdělávání - ';
    private const SENDER = 'info';

    public function __construct(
        private MailInterface $mail,
        private HtmlMessage $messageFactory,
        private MailSettings $settings,
        private DocumentRepoInterface $documentRepo,
    ) {
    }

    /**
     * @param array<int, array{label: string, document: \Events\Model\Entity\DocumentInterface}>|null $documents
     *        H2d: dokumenty z visitor_job_request_document; null = životopis a dopis ze sloupců zájmu
     */
    public function sendToRepresentative(VisitorJobRequestInterface $jobRequest, JobInterface $job, string $email, string $name,
            ?array $documents = null): void {
        $body = $this->messageFactory->create(self::MESSAGES . 'pracovni-udaje-navstevnika.php', [
            'data_logo_grafia' => $this->settings->logoDataUri('grafia'),
            'visitorJobRequest' => $jobRequest,
            'job' => $job,
        ]);
        $this->send(self::SUBJECT_PREFIX . 'zájemce o pozici ' . $job->getNazev() . '.', $body,
                $this->attachmentsOf($documents ?? $this->documentList($jobRequest)), $email, $name);
    }

    /** @param array<int, array{label: string, document: \Events\Model\Entity\DocumentInterface}>|null $documents */
    public function sendConfirmationToVisitor(VisitorJobRequestInterface $jobRequest, JobInterface $job, string $email,
            ?array $documents = null): void {
        $body = $this->messageFactory->create(self::MESSAGES . 'potvrzeni-zajmu-o-pozici.php', [
            'data_logo_grafia' => $this->settings->logoDataUri('grafia'),
            'visitorJobRequest' => $jobRequest,
            'job' => $job,
            'documentNames' => $this->namesOf($documents ?? $this->documentList($jobRequest)),
        ]);
        $name = trim($jobRequest->getName() . ' ' . $jobRequest->getSurname());
        $this->send(self::SUBJECT_PREFIX . 'odeslaný zájem o pozici ' . $job->getNazev() . '.', $body, [], $email, $name);
    }

    private function send(string $subject, string $body, array $attachments, string $email, string $name): void {
        $this->mail->mail((new Assembly())
            ->setContent((new Content())->setSubject($subject)->setHtml($body)->setAttachments($attachments))
            ->setParty($this->settings->party(self::SENDER)->addTo($email, $name)));
    }

    /**
     * H2d (#333): doplněné dokumenty k už odeslanému zájmu – zástupci firmy, v příloze jen nové soubory.
     *
     * @param array<int, array{label: string, document: \Events\Model\Entity\DocumentInterface}> $documents
     */
    public function sendAddedDocuments(VisitorJobRequestInterface $jobRequest, JobInterface $job, string $email, string $name,
            array $documents): void {
        $body = $this->messageFactory->create(self::MESSAGES . 'doplnene-dokumenty.php', [
            'data_logo_grafia' => $this->settings->logoDataUri('grafia'),
            'visitorJobRequest' => $jobRequest,
            'job' => $job,
            'documentNames' => $this->namesOf($documents),
            'forVisitor' => false,
        ]);
        $this->send(self::SUBJECT_PREFIX . 'doplněné dokumenty zájemce o pozici ' . $job->getNazev() . '.', $body,
                $this->attachmentsOf($documents), $email, $name);
    }

    /** @param array<int, array{label: string, document: \Events\Model\Entity\DocumentInterface}> $documents */
    public function sendAddedConfirmationToVisitor(VisitorJobRequestInterface $jobRequest, JobInterface $job, string $email,
            array $documents): void {
        $body = $this->messageFactory->create(self::MESSAGES . 'doplnene-dokumenty.php', [
            'data_logo_grafia' => $this->settings->logoDataUri('grafia'),
            'visitorJobRequest' => $jobRequest,
            'job' => $job,
            'documentNames' => $this->namesOf($documents),
            'forVisitor' => true,
        ]);
        $name = trim($jobRequest->getName() . ' ' . $jobRequest->getSurname());
        $this->send(self::SUBJECT_PREFIX . 'doplněné dokumenty k zájmu o pozici ' . $job->getNazev() . '.', $body, [], $email, $name);
    }

    /**
     * @param array<int, array{label: string, document: \Events\Model\Entity\DocumentInterface}> $documents
     * @return StringAttachment[]
     */
    private function attachmentsOf(array $documents): array {
        $attachments = [];
        foreach ($documents as $item) {
            $attachments[] = (new StringAttachment())
                ->setStringAttachment($item['document']->getContent())
                ->setAltText($item['label'] . ' - ' . $item['document']->getDocumentFilename());   // PHPMailer: název souboru přílohy
        }
        return $attachments;
    }

    /**
     * @param array<int, array{label: string, document: \Events\Model\Entity\DocumentInterface}> $documents
     * @return array<int, array{label: string, filename: string}>
     */
    private function namesOf(array $documents): array {
        return array_map(fn($item) => ['label' => $item['label'], 'filename' => (string) $item['document']->getDocumentFilename()], $documents);
    }

    /** Životopis a dopis ze sloupců zájmu (do H2d). */
    private function documentList(VisitorJobRequestInterface $jobRequest): array {
        $ret = [];
        foreach ($this->documents($jobRequest) as $label => $document) {
            $ret[] = ['label' => $label, 'document' => $document];
        }
        return $ret;
    }

    private function documents(VisitorJobRequestInterface $jobRequest): array {
        $documents = [];
        foreach (['Životopis' => $jobRequest->getCvDocument(), 'Motivační dopis' => $jobRequest->getLetterDocument()] as $label => $id) {
            $document = isset($id) ? $this->documentRepo->get($id) : null;
            if (isset($document) && (string) $document->getContent() !== '') {
                $documents[$label] = $document;
            }
        }
        return $documents;
    }
}
