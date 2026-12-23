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

use Access\Enum\RoleEnum;
use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Pes\Http\Factory\ResponseFactory;

/**
 * H2c (#332): čtení souborů dokumentů – z profilu návštěvníka a ze zájmu o pozici.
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
            protected RepresentativeRepoInterface $representativeRepo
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
        return $this->fileResponse($request, $ids, $documentId);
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
