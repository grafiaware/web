<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\SchemaStructureNormalizer;
use PHPUnit\Framework\TestCase;

final class SchemaStructureNormalizerTest extends TestCase
{
    public function testNullableEmptyStringDefaultIsPreserved(): void
    {
        // information_schema / PDO: COLUMN_DEFAULT = ''
        $this->assertSame('', SchemaStructureNormalizer::defaultValue('', true));
        // dump token DEFAULT ''
        $this->assertSame('', SchemaStructureNormalizer::defaultValue("''", true));
        $this->assertSame('', SchemaStructureNormalizer::defaultValue('""', true));
    }

    public function testSqlNullDefaultIsNull(): void
    {
        $this->assertNull(SchemaStructureNormalizer::defaultValue(null, true));
        $this->assertNull(SchemaStructureNormalizer::defaultValue('NULL', true));
        $this->assertNull(SchemaStructureNormalizer::defaultValue('null', false));
    }

    public function testNotNullBareEmptyBecomesNull(): void
    {
        // MySQL 5.6 quirk: NOT NULL bez DEFAULT → IS často ''
        $this->assertNull(SchemaStructureNormalizer::defaultValue('', false));
        // Explicitní DEFAULT '' u NOT NULL (dump) — po strip uvozovek stejná cesta
        $this->assertNull(SchemaStructureNormalizer::defaultValue("''", false));
    }

    public function testNonEmptyDefaults(): void
    {
        $this->assertSame('0', SchemaStructureNormalizer::defaultValue('0', true));
        $this->assertSame('abc', SchemaStructureNormalizer::defaultValue("'ABC'", true));
        $this->assertSame('current_timestamp()', SchemaStructureNormalizer::defaultValue('CURRENT_TIMESTAMP', true));
    }

    public function testViewDefinitionIgnoresDefinerAlgorithmAndSqlSecurity(): void
    {
        $select = 'select `node`.`uid` AS `uidqq` from (`hierarchy` `node`)';
        $withMeta = 'CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` '
            . 'SQL SECURITY DEFINER VIEW `fulltree` AS ' . $select;
        $withoutMeta = 'CREATE VIEW `fulltree` AS ' . $select;
        $invoker = 'CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `fulltree` AS ' . $select;

        $a = SchemaStructureNormalizer::viewDefinition($withMeta);
        $b = SchemaStructureNormalizer::viewDefinition($withoutMeta);
        $c = SchemaStructureNormalizer::viewDefinition($invoker);
        $d = SchemaStructureNormalizer::viewDefinition($select);

        $this->assertSame($a, $b);
        $this->assertSame($a, $c);
        $this->assertSame($a, $d);
        $this->assertStringNotContainsString('definer', $a);
        $this->assertStringNotContainsString('algorithm', $a);
        $this->assertStringNotContainsString('security', $a);
        $this->assertStringNotContainsString('create', $a);
        $this->assertStringNotContainsString('view', $a);
    }

    public function testViewDefinitionStripsHostingSchemaQualification(): void
    {
        $dumpBody = 'select `node`.`uid` AS `uidqq` from (`hierarchy` `node` '
            . 'join `hierarchy` `parent` on((`node`.`left_node` between `parent`.`left_node` '
            . 'and `parent`.`right_node`))) group by `node`.`uid`';
        $liveMaria = 'select `revoluceorg01`.`node`.`uid` AS `uidqq` from '
            . '(`revoluceorg01`.`hierarchy` `node` join `revoluceorg01`.`hierarchy` `parent` '
            . 'on((`revoluceorg01`.`node`.`left_node` between `revoluceorg01`.`parent`.`left_node` '
            . 'and `revoluceorg01`.`parent`.`right_node`))) group by `revoluceorg01`.`node`.`uid`';

        $expected = SchemaStructureNormalizer::viewDefinition($dumpBody);
        $actual = SchemaStructureNormalizer::viewDefinition($liveMaria, 'revoluceorg01');
        $this->assertSame($expected, $actual);
    }

    public function testViewDefinitionDifferentSelectBodiesDiffer(): void
    {
        $a = SchemaStructureNormalizer::viewDefinition(
            'CREATE VIEW `v` AS select `uid` from `hierarchy`'
        );
        $b = SchemaStructureNormalizer::viewDefinition(
            'CREATE VIEW `v` AS select `uid`, `parent_uid` from `hierarchy`'
        );
        $this->assertNotSame($a, $b);
    }

    public function testViewDefinitionMysqlVersusMariadbCreateFormatsMatch(): void
    {
        // MySQL-style dump (po sanitizeru: bez DEFINER, INVOKER)
        $mysqlDump = 'CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `hierarchy_view` AS '
            . 'select `hierarchy`.`uid` AS `uid`,`menu_item`.`title` AS `title` '
            . 'from (`hierarchy` left join `menu_item` on((`hierarchy`.`uid` = `menu_item`.`uid_fk`)))';
        // MariaDB SHOW CREATE VIEW (DEFINER + SQL SECURITY DEFINER)
        $mariaShow = 'CREATE ALGORITHM=UNDEFINED DEFINER=`najdisicz004`@`%` SQL SECURITY DEFINER '
            . 'VIEW `hierarchy_view` AS select `hierarchy`.`uid` AS `uid`,`menu_item`.`title` AS `title` '
            . 'from (`hierarchy` left join `menu_item` on((`hierarchy`.`uid` = `menu_item`.`uid_fk`)))';
        // information_schema.VIEW_DEFINITION (jen SELECT, často s DB jménem)
        $mariaIs = 'select `hostdb`.`hierarchy`.`uid` AS `uid`,`hostdb`.`menu_item`.`title` AS `title` '
            . 'from (`hostdb`.`hierarchy` left join `hostdb`.`menu_item` '
            . 'on((`hostdb`.`hierarchy`.`uid` = `hostdb`.`menu_item`.`uid_fk`)))';

        $fromDump = SchemaStructureNormalizer::viewDefinition($mysqlDump);
        $fromShow = SchemaStructureNormalizer::viewDefinition($mariaShow);
        $fromIs = SchemaStructureNormalizer::viewDefinition($mariaIs, 'hostdb');

        $this->assertSame($fromDump, $fromShow);
        $this->assertSame($fromDump, $fromIs);
    }

    /**
     * Hosting po #278: fulltree — MySQL obalí (count(x) - 1), MariaDB ne;
     * hierarchy_view — on((a = b)) vs on(a = b). Gate čte VIEW_DEFINITION (ne SHOW CREATE).
     */
    public function testViewDefinitionFulltreeMysqlDumpMatchesMariadbLive(): void
    {
        $mysqlDump = 'CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `fulltree` AS '
            . 'select `node`.`uid` AS `uidqq`,(count(`parent`.`uid`) - 1) AS `depth`,'
            . '`node`.`left_node` AS `left_node`,`node`.`right_node` AS `right_node`,'
            . '`node`.`parent_uid` AS `parent_uid` from (`hierarchy` `node` join `hierarchy` `parent` '
            . 'on((`node`.`left_node` between `parent`.`left_node` and `parent`.`right_node`))) '
            . 'group by `node`.`uid`';

        // SHOW CREATE VIEW na hostingu (MariaDB) — formální rozdíly závorek / case
        $mariaShow = 'CREATE ALGORITHM=UNDEFINED DEFINER=`revoluceorg001`@`%` SQL SECURITY INVOKER '
            . 'VIEW `fulltree` AS select `node`.`uid` AS `uidqq`, COUNT(`parent`.`uid`) - 1 AS `depth`,'
            . '`node`.`left_node` AS `left_node`,`node`.`right_node` AS `right_node`,'
            . '`node`.`parent_uid` AS `parent_uid` FROM (`hierarchy` `node` JOIN `hierarchy` `parent` '
            . 'ON (`node`.`left_node` BETWEEN `parent`.`left_node` AND `parent`.`right_node`)) '
            . 'GROUP BY `node`.`uid`';

        // information_schema.VIEWS.VIEW_DEFINITION (to gate skutečně čte)
        $mariaIs = 'select `revoluceorg01`.`node`.`uid` AS `uidqq`,'
            . 'count(`revoluceorg01`.`parent`.`uid`) - 1 AS `depth`,'
            . '`revoluceorg01`.`node`.`left_node` AS `left_node`,'
            . '`revoluceorg01`.`node`.`right_node` AS `right_node`,'
            . '`revoluceorg01`.`node`.`parent_uid` AS `parent_uid` '
            . 'from (`revoluceorg01`.`hierarchy` `node` join `revoluceorg01`.`hierarchy` `parent` '
            . 'on(`revoluceorg01`.`node`.`left_node` between `revoluceorg01`.`parent`.`left_node` '
            . 'and `revoluceorg01`.`parent`.`right_node`)) group by `revoluceorg01`.`node`.`uid`';

        $fromDump = SchemaStructureNormalizer::viewDefinition($mysqlDump);
        $fromShow = SchemaStructureNormalizer::viewDefinition($mariaShow);
        $fromIs = SchemaStructureNormalizer::viewDefinition($mariaIs, 'revoluceorg01');

        $this->assertSame($fromDump, $fromShow, 'dump vs SHOW CREATE VIEW');
        $this->assertSame($fromDump, $fromIs, 'dump vs VIEW_DEFINITION + schema');
        $this->assertStringNotContainsString('(count(', $fromDump);
    }

    public function testViewDefinitionHierarchyViewMysqlDumpMatchesMariadbLive(): void
    {
        $mysqlDump = 'CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `hierarchy_view` AS '
            . 'select `hierarchy`.`uid` AS `uid`,`hierarchy`.`left_node` AS `left_node`,'
            . '`hierarchy`.`right_node` AS `right_node`,`hierarchy`.`parent_uid` AS `parent_uid`,'
            . '`menu_item`.`lang_code_fk` AS `lang_code`,`menu_item`.`uid_fk` AS `uid_fk`,'
            . '`menu_item`.`id` AS `id`,`menu_item`.`api_module_fk` AS `api_module_fk`,'
            . '`menu_item`.`api_generator_fk` AS `api_generator_fk`,`menu_item`.`list` AS `list`,'
            . '`menu_item`.`order` AS `order`,`menu_item`.`title` AS `title`,'
            . '`menu_item`.`active` AS `active`,`menu_item`.`auto_generated` AS `auto_generated` '
            . 'from (`hierarchy` left join `menu_item` on((`hierarchy`.`uid` = `menu_item`.`uid_fk`)))';

        $mariaIs = 'select `hierarchy`.`uid` AS `uid`,`hierarchy`.`left_node` AS `left_node`,'
            . '`hierarchy`.`right_node` AS `right_node`,`hierarchy`.`parent_uid` AS `parent_uid`,'
            . '`menu_item`.`lang_code_fk` AS `lang_code`,`menu_item`.`uid_fk` AS `uid_fk`,'
            . '`menu_item`.`id` AS `id`,`menu_item`.`api_module_fk` AS `api_module_fk`,'
            . '`menu_item`.`api_generator_fk` AS `api_generator_fk`,`menu_item`.`list` AS `list`,'
            . '`menu_item`.`order` AS `order`,`menu_item`.`title` AS `title`,'
            . '`menu_item`.`active` AS `active`,`menu_item`.`auto_generated` AS `auto_generated` '
            . 'from (`hierarchy` left join `menu_item` on(`hierarchy`.`uid` = `menu_item`.`uid_fk`))';

        $this->assertSame(
            SchemaStructureNormalizer::viewDefinition($mysqlDump),
            SchemaStructureNormalizer::viewDefinition($mariaIs)
        );
    }

    public function testViewDefinitionReportsSemanticDifferences(): void
    {
        $base = 'select `node`.`uid` AS `uidqq`,(count(`parent`.`uid`) - 1) AS `depth` '
            . 'from (`hierarchy` `node` join `hierarchy` `parent` '
            . 'on((`node`.`left_node` between `parent`.`left_node` and `parent`.`right_node`))) '
            . 'group by `node`.`uid`';

        $changedNumber = 'select `node`.`uid` AS `uidqq`,(count(`parent`.`uid`) - 2) AS `depth` '
            . 'from (`hierarchy` `node` join `hierarchy` `parent` '
            . 'on((`node`.`left_node` between `parent`.`left_node` and `parent`.`right_node`))) '
            . 'group by `node`.`uid`';

        $changedColumn = 'select `node`.`parent_uid` AS `uidqq`,(count(`parent`.`uid`) - 1) AS `depth` '
            . 'from (`hierarchy` `node` join `hierarchy` `parent` '
            . 'on((`node`.`left_node` between `parent`.`left_node` and `parent`.`right_node`))) '
            . 'group by `node`.`uid`';

        $changedJoin = 'select `node`.`uid` AS `uidqq`,(count(`parent`.`uid`) - 1) AS `depth` '
            . 'from (`hierarchy` `node` left join `hierarchy` `parent` '
            . 'on((`node`.`left_node` between `parent`.`left_node` and `parent`.`right_node`))) '
            . 'group by `node`.`uid`';

        $a = SchemaStructureNormalizer::viewDefinition($base);
        $this->assertNotSame($a, SchemaStructureNormalizer::viewDefinition($changedNumber));
        $this->assertNotSame($a, SchemaStructureNormalizer::viewDefinition($changedColumn));
        $this->assertNotSame($a, SchemaStructureNormalizer::viewDefinition($changedJoin));
    }

    public function testViewDefinitionKeepsRequiredParensForAssociativity(): void
    {
        $a = SchemaStructureNormalizer::viewDefinition('select a - (b - c) as x from t');
        $b = SchemaStructureNormalizer::viewDefinition('select (a - b) - c as x from t');
        $this->assertNotSame($a, $b);
        $this->assertStringContainsString('a - (b - c)', $a);
    }

    /**
     * Hosting SHOW CREATE / GUI „information_schema“ s VIEW `db`.`pocet_pozic` AS —
     * dřívější extract podle jednoslovného jména view nechal CREATE… prefix → false positive.
     */
    public function testViewDefinitionHostingPocetPozicShowCreateMatchesDumpSelect(): void
    {
        $dumpSelect = 'select `company`.`name` AS `name`,count(`company`.`name`) AS `pocet_pozic` '
            . 'from (`company` join `job` on(`company`.`id` = `job`.`company_id`)) '
            . 'where `company`.`version_fk` = \'2026\' and `job`.`published` = 1 '
            . 'group by `company`.`name` order by `company`.`name`';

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

        $fromDump = SchemaStructureNormalizer::viewDefinition($dumpSelect);
        $fromHost = SchemaStructureNormalizer::viewDefinition($hostingShowCreate, 'revoluceorg02');

        $this->assertSame($fromDump, $fromHost);
        $this->assertStringStartsWith('select ', $fromHost);
        $this->assertStringNotContainsString('definer', $fromHost);
        $this->assertStringNotContainsString('create algorithm', $fromHost);
    }
}
