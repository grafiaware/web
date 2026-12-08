<?php
use Site\ConfigurationCache;

// I0 (#181): stránka firmy v ročníku 2027 – společná šablona presenter/company-year.php (archiv podle company_version.archive)
$yearPath = '2027';
$version_fk = '2027';

require __DIR__.'/../company_id_from_item_title.php';

include ConfigurationCache::eventTemplates()['templates']."presenter/company-year.php";

// proměnné pro files/pdf/template.php
$filePath = ConfigurationCache::files()['@presenter']."/smycka/$yearPath/";
$file = isset($companyName) ? "$companyName.pdf" : '';
if ($file && is_readable($filePath.$file)) {
    include ConfigurationCache::commonTemplates()['templates']."files/pdf/template.php";
}
