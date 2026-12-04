<?php
use Pes\Core\Text\Text;
use Pes\Core\Text\Html;
use Pes\View\Renderer\PhpTemplateRendererInterface;

use Events\Model\Repository\CompanyRepo;
use Events\Model\Repository\CompanyRepoInterface;

use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface;
use Access\Enum\RoleEnum;

/** @var PhpTemplateRendererInterface $this */


/** @var StatusViewModelInterface $statusViewModel */
$statusViewModel = $container->get(StatusViewModel::class);
$representativeActions = $statusViewModel->getRepresentativeActions();
$getEditable = isset($representativeActions) ? $representativeActions->getDataEditable() : false;   //TODO: SV editace dat pro events admin
$userRole = $statusViewModel->getUserRole();
if ( $userRole == RoleEnum::EVENTS_ADMINISTRATOR) {

    /** @var CompanyRepoInterface $companyRepo */
    $companyRepo = $container->get(CompanyRepo::class );
    $companies = $companyRepo->findAll();
    $pStyle = ['style'=>'color: red;'];
    
    echo Html::tag('h4', $pStyle, "Cyklus pro všechny company");
        echo Html::tag('div', 
                [
                    'class'=>'cascade nazev-firmy',
                    'data-red-apiuri'=>"events/v1/data/company?version_fk=".rawurlencode($container->get(\Events\Service\Company\CompanyYearService::class)->currentVersion()),   // I0 (#181)
                ]
            );
        
    // I0 (#181): IČ firem
    if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.firmy-rocniky')) {
        include \Site\ConfigurationCache::eventTemplates()['templates']."company-year/registration-numbers.php";
    }
} else {
    echo Html::p("Stránka je určena pouze pro administraci.", ["class"=>"ui orange segment"]);
    
}
