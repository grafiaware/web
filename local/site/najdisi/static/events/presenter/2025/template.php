<?php /*$exhibitionStand = 'Agentur_fur_Arbeit_Cham.png';*/
use Site\ConfigurationCache;

// I0 (#181): stránka firmy v ročníku 2025 – archivní ročník (údaje o firmě bez kontaktů, názvy pozic)
$version_fk = '2025';
$archive = true;

require __DIR__.'/../company_id_from_item_title.php';
include ConfigurationCache::eventTemplates()['templates']."presenter/company-year.php";
