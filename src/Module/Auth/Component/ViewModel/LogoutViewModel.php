<?php

namespace Auth\Component\ViewModel;

use Component\ViewModel\ViewModelAbstract;
use Component\ViewModel\StatusViewModelInterface;

use ArrayIterator;

/**
 * Description of LoginLogoutViewModel
 *
 * @author pes2704
 */
class LogoutViewModel extends ViewModelAbstract implements LogoutViewModelInterface {

    private $status;

    public function __construct(StatusViewModelInterface $status) {
        $this->status = $status;
    }

    public function getUserLoginName(): string {
        return $this->status->getUserLoginName() ?? '';
    }

    public function getUserRole(): string {
        return $this->status->getUserRole() ?? '';
    }

    /** A11: má uživatel zapnutou editaci obsahu webu (red) nebo údajů firmy (events)? */
    private function isEditActive(): bool {
        $editor = $this->status->getEditorActions();
        $representative = $this->status->getRepresentativeActions();
        return ($editor !== null && $editor->presentEditableContent())
            || ($representative !== null && (bool) $representative->getDataEditable());
    }

    public function getIterator(): ArrayIterator {
        return new ArrayIterator([
            'userName' => $this->status->getUserNameForDisplay() ?? '',
            'loginName' => $this->getUserLoginName(),
            'displayName' => $this->status->getUserDisplayName() ?? '',
            'userRole' => $this->getUserRole(),
            // A11 (#107): panel „Můj účet“ – kolečko s iniciálami a ukazatel editace
            'initials' => \Access\User\UserInitials::initials($this->status->getUserNameForDisplay()),
            'avatarColor' => \Access\User\UserInitials::color($this->status->getUserLoginName()),
            'editActive' => $this->isEditActive(),
        ]);
    }
}
