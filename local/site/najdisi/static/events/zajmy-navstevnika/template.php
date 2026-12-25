<?php
/**
 * Můj profil → Zájmy o pozice (#170, ADR 004 oblast navstevnik): všechny zájmy přihlášeného návštěvníka o pozice.
 * Každý zájem je komponenta zájmu o pozici (jako na stránce pozice) – údaje, dokumenty, doplnění a odeslání (H2d).
 */
use Pes\Core\Text\Html;
use Access\Enum\RoleEnum;
use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface;
use Events\Model\Repository\VisitorJobRequestRepo;
use Events\Model\Repository\JobRepo;
use Events\Model\Repository\CompanyRepo;

/** @var StatusViewModelInterface $statusViewModel */
$statusViewModel = $container->get(StatusViewModel::class);
$role = $statusViewModel->getUserRole();
$loginName = $statusViewModel->getUserLoginName();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$ts = fn($v) => $v instanceof DateTimeInterface ? $v->format('Y-m-d H:i:s') : (string) $v;

if (!isset($role) || $role !== RoleEnum::VISITOR) {
    echo Html::tag('div', ['class' => 'ui blue segment'], Html::p('Stránka je určena pouze přihlášenému návštěvníkovi.'));
    return;
}
$requests = $container->get(VisitorJobRequestRepo::class)->find('login_login_name = :login', [':login' => $loginName]);
usort($requests, fn($a, $b) => strcmp($ts($b->getCreated()), $ts($a->getCreated())));
$jobRepo = $container->get(JobRepo::class);
$companyRepo = $container->get(CompanyRepo::class);
?>
<div class="ui segment">
    <h3 class="ui header">Zájmy o pozice</h3>
    <?php if (!$requests): ?>
        <p>Zatím jste neodeslali zájem o žádnou pozici. Pozice najdete v Nabídce pracovních pozic.</p>
    <?php endif; ?>
    <?php foreach ($requests as $request):
        $job = $jobRepo->get($request->getJobId());
        if (!isset($job)) { continue; }
        $company = $companyRepo->get($job->getCompanyId());
        $created = $ts($request->getCreated()) !== '' ? (new DateTimeImmutable($ts($request->getCreated())))->format('j. n. Y') : ''; ?>
        <div class="ui segment">
            <h4 class="ui header">
                <?= $e($job->getNazev()) ?>
                <div class="sub header"><?= $e(isset($company) ? $company->getDisplayName() : '') ?><?= $created ? ' · odesláno ' . $e($created) : '' ?></div>
            </h4>
            <?= Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => "events/v1/data/job/{$job->getId()}/jobrequest/$loginName"]) ?>
        </div>
    <?php endforeach; ?>
</div>
