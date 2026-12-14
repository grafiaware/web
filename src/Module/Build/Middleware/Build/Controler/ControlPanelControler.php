<?php

/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Scripting/PHPClass.php to edit this template
 */

namespace Build\Middleware\Build\Controler;

use Psr\Http\Message\ServerRequestInterface;

use Build\Migration\ReleaseBaseline;
use Firewall\Middleware\OperatorAccess\OperatorAccessPolicy;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use Container\BuildContainerConfigurator;

use Pes\Core\Text\Html;

/**
 * Description of BuildControlPanel
 *
 * @author pes2704
 */
class ControlPanelControler  extends BuildControlerAbstract {
    public function panel(ServerRequestInterface $request) {
        $configurator = new BuildContainerConfigurator();
        $prikazy['Vypiš konfiguraci'] = 'build/listconfig';
        $prikazy['Vytvoř novou databázi'] = 'build/createdb';
        $prikazy['Smaž databázi'] = 'build/dropdb';
        $prikazy['Vytvoř databázové uživatele'] = 'build/createusers';
        $prikazy['Smaž databázové uživatele'] = 'build/dropusers';
        $prikazy['Smaž tabulky z databáze'] = 'build/droptables';
        $prikazy['Převeď starou databázi na novou'] = 'build/convert';
        $prikazy['Naplň novou databázi základními daty'] = 'build/make';
        $prikazy['Importuj starou databázi do položky menu (do db v nové struktuře)'] = 'build/import';
        $production = defined('PES_RUNNING_ON_PRODUCTION_HOST') && PES_RUNNING_ON_PRODUCTION_HOST;
        $html[] = "<h3>Panel</h3>";
        if ($production) {
            $html[] = "<p>Produkční server (hosting): staré akce build panelu (výpis konfigurace, "
                . "vytvoření/smazání DB a uživatelů, smazání tabulek, převod, make, import) "
                . "nejsou dostupné — databáze a účty zakládá hosting. Zůstávají jen migrace níže.</p>";
        }
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        $html[] =  "<div>";
        foreach ($prikazy as $title => $uri) {
            if ($production && $policy->isForbiddenOnProduction('/' . $uri)) {
                continue;
            }
            $html[] = $this->form($title, $uri);
        }
        $html[] = "</div>";
        $baseline = ReleaseBaseline::PRODUCTION;
        $html[] = "<h3>Migrace databází</h3>";
        $html[] = "<p>Verzeované SQL z <code>migrations/{red|auth|events}/</code>. "
            . "Žurnál <code>schema_migrations</code> je <strong>per DB instance</strong>. "
            . "Produkční baseline marker: <code>{$baseline}</code> (rok YYYY).</p>";
        if ($production) {
            $html[] = "<p><strong>Hosting (existující DB s daty, struktura už sedí s baseline dumpem):</strong> "
                . "pro každou DB zvlášť <em>Stav</em> → <em>Baseline {$baseline} bez SQL</em> "
                . "→ <em>Spusť migrace</em>. Baseline jen vytvoří žurnál a zapíše marker "
                . "<code>{$baseline}</code> — <strong>nespouští dump ani migrace</strong>, data nemění. "
                . "Až potom migrate aplikuje pending soubory novější než {$baseline}.</p>";
        } else {
            $html[] = "<p>Vývoj: typicky obnov dump → baseline {$baseline} (pokud schema sedí) "
                . "→ migrate na pending. Pořadí tlačítek: Stav → Baseline → Spusť migrace.</p>";
        }
        $html[] = "<div>";
        foreach (['red', 'auth', 'events'] as $target) {
            $html[] = $this->migrationForm('Stav migrací (' . $target . ')', 'build/migrations/status', $target);
            $html[] = $this->migrationForm(
                'Baseline ' . $baseline . ' bez SQL (' . $target . ')',
                'build/migrations/baseline',
                $target,
                $baseline
            );
            $html[] = $this->migrationForm('Spusť migrace (' . $target . ')', 'build/migrations/migrate', $target);
        }
        $html[] = "</div>";
        return $this->createStringOKResponse($this->page($request, $html));
    }
    
    private function page(ServerRequestInterface $request, $formsHtmlArray) {
        // XAMPP: /web/; Docker DocumentRoot = kořen repo: / (ne natvrdo /web/)
        return 
        Html::tag('head',[],
            Html::tag('base', ['href' => $this->getBasePath($request)])
        )
        .
        Html::tag('body', [],
                $formsHtmlArray
        );
    }
    
    private function form($title, $uri) {
        return 
            Html::tag("form", ["method"=>"POST", "action"=>$uri],
                    Html::input("uri", $title, ["uri"=>$uri], ["type"=>"submit", "size"=>"8", "maxlength"=>"10", 'style'=>'margin-left: 1em;'], [])
                );
    }

    private function migrationForm(string $title, string $uri, string $target, ?string $release = null): string
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUri = htmlspecialchars($uri, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeTarget = htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $releaseField = '';
        if ($release !== null) {
            $safeRelease = htmlspecialchars($release, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $releaseField = '<input type="hidden" name="release" value="' . $safeRelease . '">';
        }

        return '<form method="POST" action="' . $safeUri . '" style="margin-bottom: 0.5em;">'
            . '<input type="hidden" name="target" value="' . $safeTarget . '">'
            . $releaseField
            . '<input type="submit" value="' . $safeTitle . '" style="margin-left: 1em;">'
            . '</form>';
    }
}
