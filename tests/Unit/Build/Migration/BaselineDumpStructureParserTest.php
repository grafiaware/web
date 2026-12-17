<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\BaselineDumpPaths;
use Build\Migration\BaselineDumpStructureParser;
use Build\Migration\MigrationTarget;
use Build\Migration\SchemaStructure;
use Build\Migration\SchemaStructureComparer;
use Build\Migration\SchemaStructureNormalizer;
use PHPUnit\Framework\TestCase;

final class BaselineDumpStructureParserTest extends TestCase
{
    public function testParsesAuthBaselineTablesColumnsIndexesAndFks(): void
    {
        $path = $this->baselineOrSkip(MigrationTarget::Auth);
        $this->assertFileIsReadable($path);

        $structure = BaselineDumpStructureParser::parseFile($path);
        $tables = $structure->tables();

        $this->assertSame(
            ['credentials', 'login', 'registration', 'role'],
            array_keys($tables)
        );

        $credentials = $tables['credentials'];
        $this->assertArrayHasKey('login_name_fk', $credentials['columns']);
        $this->assertArrayHasKey('password_hash', $credentials['columns']);
        $this->assertFalse($credentials['columns']['login_name_fk']['nullable']);
        $this->assertTrue($credentials['columns']['role_fk']['nullable']);
        $this->assertSame('primary', $credentials['indexes']['primary']['name']);
        $this->assertSame(['login_name_fk'], $credentials['indexes']['primary']['columns']);
        $this->assertSame('INDEX', $credentials['indexes']['c_idx']['type']);
        $this->assertNotEmpty($credentials['foreign_keys']);
        $this->assertSame('innodb', $credentials['engine']);
        $this->assertSame('utf8mb3', $credentials['charset']);
    }

    public function testParsesEventsCompanyWithCompositeUniqueAndFk(): void
    {
        $path = $this->baselineOrSkip(MigrationTarget::Events);
        $structure = BaselineDumpStructureParser::parseFile($path);
        $company = $structure->table('company');
        $this->assertNotNull($company);
        $this->assertSame('int unsigned', $company['columns']['id']['type']);
        $this->assertStringContainsString('auto_increment', $company['columns']['id']['extra']);
        $this->assertSame('UNIQUE', $company['indexes']['name_and_version_unique']['type']);
        $this->assertSame(['name', 'version_fk'], $company['indexes']['name_and_version_unique']['columns']);
        $this->assertNotEmpty($company['foreign_keys']);
    }

    public function testParsesRedPaperFulltextAndFk(): void
    {
        $path = $this->baselineOrSkip(MigrationTarget::Red);
        $structure = BaselineDumpStructureParser::parseFile($path);
        $paper = $structure->table('paper');
        $this->assertNotNull($paper);
        $this->assertSame('FULLTEXT', $paper['indexes']['searchpaper']['type']);
        $this->assertSame(['headline', 'perex'], $paper['indexes']['searchpaper']['columns']);
        $this->assertSame('utf8mb3', $paper['charset']); // dump CHARSET=utf8 → utf8mb3
        // Baseline dump není v gitu; počet tabulek se liší podle lokálního dumpu (např. 17 vs 19).
        $this->assertNotEmpty($structure->tables());
        foreach (['paper', 'menu_item', 'hierarchy', 'item_action'] as $required) {
            $this->assertTrue($structure->hasTable($required), "baseline red dump má obsahovat tabulku {$required}");
        }
    }

    public function testComparerReportsMissingAndExtra(): void
    {
        $sql = <<<'SQL'
CREATE TABLE `login` (
  `login_name` varchar(50) NOT NULL,
  PRIMARY KEY (`login_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
SQL;
        $expected = BaselineDumpStructureParser::parse($sql);
        $actual = new SchemaStructure([
            'login' => [
                'name' => 'login',
                'engine' => 'innodb',
                'charset' => 'utf8mb3',
                'collation' => null,
                'columns' => [
                    'login_name' => [
                        'name' => 'login_name',
                        'type' => 'varchar(50)',
                        'nullable' => false,
                        'default' => null,
                        'extra' => '',
                        'charset' => 'utf8mb3',
                        'collation' => null,
                    ],
                    'extra_col' => [
                        'name' => 'extra_col',
                        'type' => 'int(11)',
                        'nullable' => true,
                        'default' => null,
                        'extra' => '',
                        'charset' => null,
                        'collation' => null,
                    ],
                ],
                'indexes' => [
                    'primary' => [
                        'name' => 'primary',
                        'type' => 'PRIMARY',
                        'columns' => ['login_name'],
                    ],
                ],
                'foreign_keys' => [],
            ],
            'orphan' => [
                'name' => 'orphan',
                'engine' => 'innodb',
                'charset' => 'utf8mb3',
                'collation' => null,
                'columns' => [],
                'indexes' => [],
                'foreign_keys' => [],
            ],
        ]);

        $diff = SchemaStructureComparer::compare($expected, $actual);
        $this->assertFalse($diff->isEmpty());
        $text = implode("\n", $diff->lines());
        $this->assertStringContainsString('navíc tabulka `orphan`', $text);
        $this->assertStringContainsString('navíc sloupec `extra_col`', $text);
    }

    public function testComparerMatchIsEmpty(): void
    {
        $sql = <<<'SQL'
CREATE TABLE `role` (
  `role` varchar(50) NOT NULL,
  PRIMARY KEY (`role`),
  UNIQUE KEY `role_UNIQUE` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
SQL;
        $expected = BaselineDumpStructureParser::parse($sql);
        $actual = BaselineDumpStructureParser::parse($sql);
        $diff = SchemaStructureComparer::compare($expected, $actual);
        $this->assertTrue($diff->isEmpty());
    }

    /**
     * False positive z PR #81: nullable DEFAULT '' v dumpu vs information_schema COLUMN_DEFAULT=''
     * (PDO string bez uvozovek) — dříve normalizer převáděl live '' → null → „default NULL ≠ dump ''“.
     */
    public function testEmptyStringDefaultMatchesInformationSchemaEmpty(): void
    {
        $sql = <<<'SQL'
CREATE TABLE `company_to_network` (
  `company_id` int(10) unsigned NOT NULL,
  `network_id` int(10) unsigned NOT NULL,
  `link` varchar(200) DEFAULT '',
  `published` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`company_id`,`network_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
SQL;
        $expected = BaselineDumpStructureParser::parse($sql);
        $this->assertSame('', $expected->table('company_to_network')['columns']['link']['default']);
        $this->assertSame('0', $expected->table('company_to_network')['columns']['published']['default']);

        // Simulace LiveSchemaStructureReader po defaultValue(COLUMN_DEFAULT, nullable):
        // IS vrací '' / '0' bez dumpových uvozovek.
        $fromLive = BaselineDumpStructureParser::parse($sql);
        $tables = $fromLive->tables();
        $tables['company_to_network']['columns']['link']['default'] =
            SchemaStructureNormalizer::defaultValue('', true);
        $tables['company_to_network']['columns']['published']['default'] =
            SchemaStructureNormalizer::defaultValue('0', true);
        $actual = new SchemaStructure($tables, $fromLive->views());

        $diff = SchemaStructureComparer::compare($expected, $actual);
        $this->assertTrue(
            $diff->isEmpty(),
            'DEFAULT \'\' nesmí hlásit NULL ≠ dump \'\': ' . implode('; ', $diff->lines())
        );
    }

    public function testNotNullImplicitEmptyDefaultMatchesMissingDumpDefault(): void
    {
        $sql = <<<'SQL'
CREATE TABLE `t` (
  `name` varchar(50) NOT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;
SQL;
        $expected = BaselineDumpStructureParser::parse($sql);
        $this->assertNull($expected->table('t')['columns']['name']['default']);

        // MySQL 5.6: NOT NULL bez DEFAULT → COLUMN_DEFAULT často ''
        $normalized = SchemaStructureNormalizer::defaultValue('', false);
        $this->assertNull($normalized);

        $tables = $expected->tables();
        $tables['t']['columns']['name']['default'] = $normalized;
        $actual = new SchemaStructure($tables, $expected->views());
        $diff = SchemaStructureComparer::compare($expected, $actual);
        $this->assertTrue($diff->isEmpty());
    }

    public function testIgnoresSchemaMigrationsTableInDump(): void
    {
        $sql = <<<'SQL'
CREATE TABLE `schema_migrations` (
  `version` varchar(64) NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB;
CREATE TABLE `login` (
  `login_name` varchar(50) NOT NULL,
  PRIMARY KEY (`login_name`)
) ENGINE=InnoDB;
SQL;
        $structure = BaselineDumpStructureParser::parse($sql);
        $this->assertFalse($structure->hasTable('schema_migrations'));
        $this->assertTrue($structure->hasTable('login'));
    }

    public function testViewComparerIgnoresDefinerButReportsBodyDiff(): void
    {
        $dumpSql = <<<'SQL'
CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `fulltree` AS
select `node`.`uid` AS `uidqq` from (`hierarchy` `node`);
SQL;
        $expected = BaselineDumpStructureParser::parse($dumpSql);

        $sameLive = new SchemaStructure(
            [],
            [
                'fulltree' => SchemaStructureNormalizer::viewDefinition(
                    'CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`%` SQL SECURITY DEFINER '
                    . 'VIEW `fulltree` AS select `node`.`uid` AS `uidqq` from (`hierarchy` `node`)',
                    'revoluceorg01'
                ),
            ]
        );
        $this->assertTrue(SchemaStructureComparer::compare($expected, $sameLive)->isEmpty());

        $differentLive = new SchemaStructure(
            [],
            [
                'fulltree' => SchemaStructureNormalizer::viewDefinition(
                    'select `node`.`uid` AS `uidqq`, 1 AS `x` from (`hierarchy` `node`)',
                    'revoluceorg01'
                ),
            ]
        );
        $diff = SchemaStructureComparer::compare($expected, $differentLive);
        $this->assertFalse($diff->isEmpty());
        $this->assertStringContainsString('view `fulltree`: definice se liší', implode("\n", $diff->lines()));
    }

    /**
     * Hosting events: mysqldump má stub SELECT 1 a pak finální VIEW ve versioned komentáři.
     * Parser musí vzít poslední definici (ne stub) a bez uzavíracího star-slash.
     */
    public function testPocetPozicMysqldumpStubThenFinalMatchesMariadbLive(): void
    {
        $path = __DIR__ . '/fixtures/events-pocet-pozic-mysqldump-fragment.sql';
        $fromDump = BaselineDumpStructureParser::parseFile($path)->views()['pocet_pozic'];

        $this->assertStringNotContainsString('*/', $fromDump);
        $this->assertDoesNotMatchRegularExpression('/\bselect\s+1\b/', $fromDump);

        $mariaLive = 'select `revoluceorg02`.`company`.`name` AS `name`,'
            . 'count(`revoluceorg02`.`company`.`name`) AS `pocet_pozic` '
            . 'from (`revoluceorg02`.`company` join `revoluceorg02`.`job` '
            . 'on(`revoluceorg02`.`company`.`id` = `revoluceorg02`.`job`.`company_id`)) '
            . 'where `revoluceorg02`.`company`.`version_fk` = \'2026\' '
            . 'and `revoluceorg02`.`job`.`published` = 1 '
            . 'group by `revoluceorg02`.`company`.`name` '
            . 'order by `revoluceorg02`.`company`.`name`';

        $hostingShowCreate = 'CREATE ALGORITHM = UNDEFINED DEFINER = `revoluceorg001`@`%` '
            . 'SQL SECURITY INVOKER VIEW `revoluceorg02`.`pocet_pozic` AS '
            . 'SELECT `revoluceorg02`.`company`.`name` AS `name`, '
            . 'COUNT(`revoluceorg02`.`company`.`name`) AS `pocet_pozic` '
            . 'FROM (`revoluceorg02`.`company` JOIN `revoluceorg02`.`job` '
            . 'ON (`revoluceorg02`.`company`.`id` = `revoluceorg02`.`job`.`company_id`)) '
            . 'WHERE `revoluceorg02`.`company`.`version_fk` = \'2026\' '
            . 'AND `revoluceorg02`.`job`.`published` = 1 '
            . 'GROUP BY `revoluceorg02`.`company`.`name` '
            . 'ORDER BY `revoluceorg02`.`company`.`name`';

        $fromLive = SchemaStructureNormalizer::viewDefinition($mariaLive, 'revoluceorg02');
        $fromShow = SchemaStructureNormalizer::viewDefinition($hostingShowCreate, 'revoluceorg02');
        $this->assertSame($fromDump, $fromLive);
        $this->assertSame($fromDump, $fromShow);

        $stubOnly = BaselineDumpStructureParser::parse(<<<'SQL'
/*!50001 CREATE VIEW `pocet_pozic` AS SELECT 1 AS `name`, 1 AS `pocet_pozic` */;
SQL);
        $this->assertNotSame(
            $fromDump,
            $stubOnly->views()['pocet_pozic'],
            'stub SELECT 1 nesmí vyjít stejně jako finální definice'
        );

        $changed = SchemaStructureNormalizer::viewDefinition(
            'select `company`.`name` AS `name`,count(`company`.`name`) AS `pocet_pozic` '
            . 'from (`company` join `job` on(`company`.`id` = `job`.`company_id`)) '
            . 'where `company`.`version_fk` = \'2025\' and `job`.`published` = 1 '
            . 'group by `company`.`name` order by `company`.`name`'
        );
        $this->assertNotSame($fromDump, $changed);
    }

    public function testNajdisiMysqldumpViewsMatchMariadbShapes(): void
    {
        $path = __DIR__ . '/fixtures/najdisi-views-mysqldump-fragment.sql';
        $views = BaselineDumpStructureParser::parseFile($path)->views();

        $this->assertSame(['fulltree', 'hierarchy_view'], array_keys($views));
        foreach ($views as $name => $body) {
            $this->assertStringNotContainsString('*/', $body, $name);
            // mysqldump stub: "select 1 as uidqq, 1 as depth, …" — ne zaměnit s "… - 1 as depth"
            $this->assertDoesNotMatchRegularExpression(
                '/\bselect\s+1\s+as\b/',
                $body,
                $name . ' stub'
            );
        }

        $fulltreeMaria = 'select `revoluceorg01`.`node`.`uid` AS `uidqq`,'
            . 'count(`revoluceorg01`.`parent`.`uid`) - 1 AS `depth`,'
            . '`revoluceorg01`.`node`.`left_node` AS `left_node`,'
            . '`revoluceorg01`.`node`.`right_node` AS `right_node`,'
            . '`revoluceorg01`.`node`.`parent_uid` AS `parent_uid` '
            . 'from (`revoluceorg01`.`hierarchy` `node` join `revoluceorg01`.`hierarchy` `parent` '
            . 'on(`revoluceorg01`.`node`.`left_node` between `revoluceorg01`.`parent`.`left_node` '
            . 'and `revoluceorg01`.`parent`.`right_node`)) '
            . 'group by `revoluceorg01`.`node`.`uid`';

        $hierarchyMaria = 'select `hierarchy`.`uid` AS `uid`,`hierarchy`.`left_node` AS `left_node`,'
            . '`hierarchy`.`right_node` AS `right_node`,`hierarchy`.`parent_uid` AS `parent_uid`,'
            . '`menu_item`.`lang_code_fk` AS `lang_code`,`menu_item`.`uid_fk` AS `uid_fk`,'
            . '`menu_item`.`id` AS `id`,`menu_item`.`api_module_fk` AS `api_module_fk`,'
            . '`menu_item`.`api_generator_fk` AS `api_generator_fk`,`menu_item`.`list` AS `list`,'
            . '`menu_item`.`order` AS `order`,`menu_item`.`title` AS `title`,'
            . '`menu_item`.`active` AS `active`,`menu_item`.`auto_generated` AS `auto_generated` '
            . 'from (`hierarchy` left join `menu_item` on(`hierarchy`.`uid` = `menu_item`.`uid_fk`))';

        $this->assertSame(
            $views['fulltree'],
            SchemaStructureNormalizer::viewDefinition($fulltreeMaria, 'revoluceorg01')
        );
        $this->assertSame(
            $views['hierarchy_view'],
            SchemaStructureNormalizer::viewDefinition($hierarchyMaria)
        );
    }

    /** Baseline dumpy nejsou v gitu (data) – v CI a v čistém klonu chybí, test se přeskočí. */
    private function baselineOrSkip(MigrationTarget $target): string
    {
        $path = BaselineDumpPaths::dumpFile($target);
        if (!is_file($path)) {
            $this->markTestSkipped('Baseline dump není k dispozici (docker/migrations není v gitu): ' . basename($path));
        }
        return $path;
    }
}
