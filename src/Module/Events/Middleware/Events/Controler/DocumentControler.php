<?php
namespace Events\Middleware\Events\Controler;

use FrontControler\FrontControlerAbstract;

use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;

use Events\Model\Repository\DocumentRepo;
use Events\Model\Repository\JobRepoInterface;
use Events\Model\Repository\RepresentativeRepoInterface;
use Events\Model\Repository\VisitorProfileRepoInterface;
use Events\Model\Repository\VisitorJobRequestRepoInterface;
use Events\Component\ViewModel\Data\JobRequestAccessTrait;
use Events\Service\Document\DocumentFile;
use Events\Service\Document\ProfileDocumentService;
use Events\Service\Document\JobRequestDocumentService;
use Events\Model\Entity\VisitorProfileInterface;
use Application\Feature\FeatureFlags;
use Access\Consent\ConsentState;
use Status\Model\Enum\FlashSeverityEnum;
use Pes\Http\Request\RequestParams;

use Access\Enum\RoleEnum;
use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Pes\Http\Factory\ResponseFactory;

/**
 * H2c (#332): soubory dokumentů – čtení z profilu návštěvníka a ze zájmu o pozici, nahrání, výměna a smazání
 * v profilu (více dokumentů s typem, přepínač vp.profil-dokumenty-vice).
 * Routy jsou vnořené pod vlastníka dokumentu; kontroluje se oprávnění k vlastníkovi i to, že dokument k němu patří.
 *
 * @author vlse2610
 */
class DocumentControler extends FrontControlerAbstract {

    use JobRequestAccessTrait;   // canSeeJobRequest – stejná pravidla jako zobrazení zájmu o pozici (#171)

    private $documentRepo;

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,                       
            DocumentRepo $documentRepo,
            private VisitorProfileRepoInterface $visitorProfileRepo,
            private VisitorJobRequestRepoInterface $visitorJobRequestRepo,
            protected JobRepoInterface $jobRepo,
            protected RepresentativeRepoInterface $representativeRepo,
            private ?ProfileDocumentService $profileDocuments = null,
            private ?JobRequestDocumentService $jobRequestDocuments = null
            ) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);        
        $this->documentRepo = $documentRepo;
    }

    /** pro JobRequestAccessTrait */
    protected ?StatusViewModelInterface $status = null;

    /**
     * GET events/v1/visitorprofile/:loginname/document/:documentId/file[?stahnout=1]
     * Smí vlastník profilu (visitor) a events administrátor.
     */
    public function visitorProfileFile(ServerRequestInterface $request, $loginname, $documentId): ResponseInterface {
        $status = $this->status();
        $role = $status->getUserRole();
        $allowed = ($role === RoleEnum::VISITOR && $status->getUserLoginName() === $loginname)
                || $role === RoleEnum::EVENTS_ADMINISTRATOR;
        if (!$allowed) {
            return $this->statusResponse(403);
        }
        $profile = $this->visitorProfileRepo->get($loginname);
        $ids = isset($profile) ? [$profile->getCvDocument(), $profile->getLetterDocument()] : [];
        if ($this->moreDocuments() && $this->profileDocuments->ownsDocument((string) $loginname, $documentId)) {
            $ids[] = $documentId;
        }
        return $this->fileResponse($request, $ids, $documentId);
    }

    /**
     * GET events/v1/job/:jobId/jobrequest/:loginname/document/:documentId/file[?stahnout=1]
     * Smí autor zájmu (visitor), zástupce firmy pozice a events administrátor (JobRequestAccessTrait).
     */
    public function jobRequestFile(ServerRequestInterface $request, $jobId, $loginname, $documentId): ResponseInterface {
        $this->status();
        if (!$this->canSeeJobRequest($jobId, $loginname)) {
            return $this->statusResponse(403);
        }
        $jobRequest = $this->visitorJobRequestRepo->get($loginname, $jobId);
        $ids = isset($jobRequest) ? [$jobRequest->getCvDocument(), $jobRequest->getLetterDocument()] : [];
        if (isset($jobRequest) && isset($this->jobRequestDocuments)
                && FeatureFlags::fromConfiguration()->isEnabled('vp.zajem-dokumenty')) {
            // H2d: zástupce firmy vidí jen dokumenty předané firmě, autor zájmu a administrátor i doplněné neodeslané
            $onlySent = $this->status()->getUserRole() === RoleEnum::REPRESENTATIVE;
            if ($this->jobRequestDocuments->ownsDocument((string) $loginname, $jobId, $documentId, $onlySent)) {
                $ids[] = $documentId;
            }
        }
        return $this->fileResponse($request, $ids, $documentId);
    }

    /**
     * POST events/v1/visitorprofile/:loginname/document – nahrání dokumentu (pole type, label a soubor).
     * Typ s max_count 1 (životopis, dopis) vymění dosavadní soubor.
     */
    public function addProfileDocument(ServerRequestInterface $request, $loginname): ResponseInterface {
        $profile = $this->editableProfile($request, (string) $loginname);
        if (!$profile instanceof VisitorProfileInterface) {
            return $profile;
        }
        $params = new RequestParams();
        $type = (string) $params->getParsedBodyParam($request, 'type');
        $file = $this->uploadedFile($request);
        if ($file === null) {
            return $this->flashRedirect($request, 'Nebyl vybrán žádný soubor. Soubor neuložen.', FlashSeverityEnum::WARNING);
        }
        $error = $this->profileDocuments->add($profile, $type, $file, $params->getParsedBodyParam($request, 'label'));
        if ($error !== null) {
            return $this->flashRedirect($request, $error . ' Soubor neuložen.', FlashSeverityEnum::WARNING);
        }
        $title = (string) ($this->profileDocuments->type($type)['title'] ?? 'Dokument');
        return $this->flashRedirect($request, "Uloženo: $title – " . basename((string) $file->getClientFilename()) . '.', FlashSeverityEnum::SUCCESS);
    }

    /** POST events/v1/visitorprofile/:loginname/document/:documentId – výměna souboru (typ a popis zůstávají). */
    public function replaceProfileDocument(ServerRequestInterface $request, $loginname, $documentId): ResponseInterface {
        $profile = $this->editableProfile($request, (string) $loginname);
        if (!$profile instanceof VisitorProfileInterface) {
            return $profile;
        }
        $file = $this->uploadedFile($request);
        if ($file === null) {
            return $this->flashRedirect($request, 'Nebyl vybrán žádný soubor. Soubor neuložen.', FlashSeverityEnum::WARNING);
        }
        $error = $this->profileDocuments->replace($profile, (int) $documentId, $file);
        if ($error !== null) {
            return $this->flashRedirect($request, $error . ' Soubor neuložen.', FlashSeverityEnum::WARNING);
        }
        return $this->flashRedirect($request, 'Soubor vyměněn: ' . basename((string) $file->getClientFilename()) . '.', FlashSeverityEnum::SUCCESS);
    }

    /** POST events/v1/visitorprofile/:loginname/document/:documentId/remove */
    public function removeProfileDocument(ServerRequestInterface $request, $loginname, $documentId): ResponseInterface {
        $profile = $this->editableProfile($request, (string) $loginname, false);
        if (!$profile instanceof VisitorProfileInterface) {
            return $profile;
        }
        if (!$this->profileDocuments->remove($profile, (int) $documentId)) {
            return $this->flashRedirect($request, 'Soubor nenalezen.', FlashSeverityEnum::WARNING);
        }
        return $this->flashRedirect($request, 'Soubor smazán. Zájmů o pozici, které jste už odeslali, se to netýká.', FlashSeverityEnum::SUCCESS);
    }

    /**
     * Profil, do kterého smí přihlášený zapisovat (vlastník – visitor, nebo events administrátor), jinak odpověď.
     * $needConsent: nahrání vyžaduje souhlas (C1), smazání ne.
     */
    private function editableProfile(ServerRequestInterface $request, string $loginname, bool $needConsent = true): VisitorProfileInterface|ResponseInterface {
        $status = $this->status();
        $role = $status->getUserRole();
        if (!isset($role)) {
            return $this->statusResponse(401);
        }
        if (!(($role === RoleEnum::VISITOR && $status->getUserLoginName() === $loginname) || $role === RoleEnum::EVENTS_ADMINISTRATOR)) {
            return $this->flashRedirect($request, 'Chyba oprávnění. Nic nebylo změněno.', FlashSeverityEnum::WARNING);
        }
        if ($needConsent && $role === RoleEnum::VISITOR && !ConsentState::mayUsePersonalData($this->statusSecurityRepo->get())) {
            return $this->flashRedirect($request, 'Údaje do profilu lze ukládat až po udělení souhlasu se zpracováním osobních údajů – '
                . 'stránka „Souhlas se zpracováním osobních údajů“ (auth/v1/consent). Nic nebylo uloženo.', FlashSeverityEnum::WARNING);
        }
        $profile = $this->visitorProfileRepo->get($loginname);
        if (!isset($profile)) {
            return $this->flashRedirect($request, 'Nejdříve uložte údaje profilu. Soubor neuložen.', FlashSeverityEnum::WARNING);
        }
        return $profile;
    }

    private function uploadedFile(ServerRequestInterface $request): ?\Psr\Http\Message\UploadedFileInterface {
        $key = VisitorProfileControler::UPLOADED_KEY . $this->status()->getUserLoginHash();
        $file = ($request->getUploadedFiles() ?? [])[$key] ?? null;
        return ($file instanceof \Psr\Http\Message\UploadedFileInterface && $file->getError() !== UPLOAD_ERR_NO_FILE) ? $file : null;
    }

    private function flashRedirect(ServerRequestInterface $request, string $message, $severity): ResponseInterface {
        $this->addFlashMessage($message, $severity);
        return $this->redirectSeeLastGet($request);
    }

    private function moreDocuments(): bool {
        return isset($this->profileDocuments) && FeatureFlags::fromConfiguration()->isEnabled('vp.profil-dokumenty-vice');
    }

    /** Dokument $documentId musí být mezi dokumenty vlastníka ($ownerDocumentIds), jinak 404. */
    private function fileResponse(ServerRequestInterface $request, array $ownerDocumentIds, $documentId): ResponseInterface {
        $ownerDocumentIds = array_map('strval', array_filter($ownerDocumentIds, fn($id) => $id !== null));
        if (!in_array((string) $documentId, $ownerDocumentIds, true)) {
            return $this->statusResponse(404);
        }
        $document = $this->documentRepo->get($documentId);
        if (!isset($document)) {
            return $this->statusResponse(404);
        }
        $download = array_key_exists('stahnout', $request->getQueryParams());
        $response = $this->createStringOKResponse((string) $document->getContent());
        foreach (DocumentFile::headers($document, $download) as $name => $value) {
            $response = $response->withHeader($name, $value);
        }
        return $response;
    }

    private function status(): StatusViewModelInterface {
        return $this->status ??= $this->container->get(StatusViewModel::class);
    }

    private function statusResponse(int $code): ResponseInterface {
        return (new ResponseFactory())->createResponse()->withStatus($code);
    }
}
