<?php
/**
 * Můj profil (#170, ADR 004 oblast navstevnik): Balíček pracovních údajů a Životopis a motivační dopis – na jednom
 * místě. Dosud byly v obou šablonách profilu (events/profil-navstevnika, vp/vp-profil-navstevnika); ty je v oblasti
 * Můj profil už nevypisují ($adminArea), v menu Red beze změny.
 */
use Pes\Core\Text\Html;
use Access\Enum\RoleEnum;
use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface;

/** @var StatusViewModelInterface $statusViewModel */
$statusViewModel = $container->get(StatusViewModel::class);
$role = $statusViewModel->getUserRole();
$loginName = $statusViewModel->getUserLoginName();

if (isset($role) && $role === RoleEnum::VISITOR) {
    echo Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => "events/v1/data/visitorprofile/$loginName"]);
    if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.profil-dokumenty')) {
        include __DIR__ . '/../profil-navstevnika/content/dokumenty.php';
    }
} else {
    echo Html::tag('div', ['class' => 'ui blue segment'], Html::p('Stránka je určena pouze přihlášenému návštěvníkovi.'));
}
