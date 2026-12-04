<?php
use Pes\Core\Text\Text;
use Pes\Core\Text\Html;

/* 
 * 
 */
// I0 (#181): od ročníku 2027 se nepoužívá – údaje firem a pozice přebírají zástupci (převzetí z minulých ročníků),
// archivní ročník se označí company_version.archive = 1. Akce přepíná původní firmy na nový ročník a ze starého
// ročníku nechá jen kopie bez pozic. Zadání docs/vp/zadani/I0.md.
echo Html::p("Pozor: od ročníku 2027 se archivace nepoužívá – údaje a pozice přebírají zástupci firem v profilu, "
        . "minulý ročník se označí jako archivní (company_version.archive).", ["class"=>"ui orange segment"]);
$title = "Archivuj ";
$uri = 'events/v1/maintenance/archivecompanies/2025/2026';
echo Html::tag("form", ["method"=>"POST", "action"=>$uri],
                    Html::input("uri", $title, ["uri"=>$uri], ["type"=>"submit", "size"=>"8", "maxlength"=>"10", 'style'=>'margin-left: 1em;'], [])
                );