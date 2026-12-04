<?php
use Site\ConfigurationCache;

// I0 (#181): stránka firmy v ročníku 2026 – společná šablona presenter/company-year.php (archiv podle company_version.archive)
$yearPath = '2026';

// $version_fk - ročník stránky, proměnná pro company_id_from_item_title.php a company-year.php
$version_fk = '2026';

require __DIR__.'/../company_id_from_item_title.php';

include ConfigurationCache::eventTemplates()['templates']."presenter/company-year.php";

// proměnné pro files/pdf/template.php
$filePath = ConfigurationCache::files()['@presenter']."/smycka/$yearPath/";   // cesta k souborům - ne path
$file = isset($companyName) ? "$companyName.pdf" : '';

// $path, $file - proměnná pro files/pdf/template.php
if ($file && is_readable($filePath.$file)) {
    include ConfigurationCache::commonTemplates()['templates']."files/pdf/template.php";
}
