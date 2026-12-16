<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\LiveSchemaStructureReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Test\Unit\Build\Migration\Support\SqliteInformationSchema;

final class LiveSchemaStructureReaderTest extends TestCase
{
    public function testReadsTablesColumnsIndexesForeignKeysAndViews(): void
    {
        $schema = new SqliteInformationSchema();
        $schema->addTable('events', 'company');
        $schema->addColumn('events', 'company', 'id', 'int(11)', 'NO', null, 'auto_increment', 1, null, null);
        $schema->addColumn('events', 'company', 'name', 'varchar(100)', 'YES', null, '', 2);
        $schema->addIndex('events', 'company', 'PRIMARY', 'id', 0);
        $schema->addTable('events', 'job');
        $schema->addColumn('events', 'job', 'id', 'int', 'NO', null, 'auto_increment', 1, null, null);
        $schema->addColumn('events', 'job', 'company_id', 'int', 'NO', null, '', 2, null, null);
        $schema->addIndex('events', 'job', 'PRIMARY', 'id', 0);
        $schema->addIndex('events', 'job', 'idx_company', 'company_id', 1);
        $schema->addForeignKey('events', 'job', 'fk_job_company', 'company_id', 'company', 'id');
        $schema->addView('events', 'pocet_pozic', "select `j`.`company_id` AS `company_id` from `job` `j`");
        $schema->addTable('events', 'schema_migrations');

        $structure = LiveSchemaStructureReader::read($schema->pdo, 'events');

        $this->assertTrue($structure->hasTable('company'));
        $this->assertTrue($structure->hasTable('job'));
        $this->assertFalse($structure->hasTable('schema_migrations'));

        $company = $structure->table('company');
        $this->assertNotNull($company);
        $this->assertSame('innodb', $company['engine']);
        $this->assertSame('utf8mb4', $company['charset']);
        $this->assertArrayHasKey('id', $company['columns']);
        $this->assertSame('int', $company['columns']['id']['type']);
        $this->assertFalse($company['columns']['id']['nullable']);
        $this->assertSame('auto_increment', $company['columns']['id']['extra']);
        $this->assertTrue($company['columns']['name']['nullable']);
        $this->assertSame('PRIMARY', $company['indexes']['primary']['type']);

        $job = $structure->table('job');
        $this->assertNotNull($job);
        $this->assertSame('INDEX', $job['indexes']['idx_company']['type']);
        $this->assertNotSame([], $job['foreign_keys']);
        $fk = array_values($job['foreign_keys'])[0];
        $this->assertSame(['company_id'], $fk['columns']);
        $this->assertSame('company', $fk['ref_table']);
        $this->assertSame('CASCADE', $fk['on_delete']);

        $views = $structure->views();
        $this->assertArrayHasKey('pocet_pozic', $views);
        $this->assertStringContainsString('company_id', $views['pocet_pozic']);
    }

    public function testEmptyDatabaseNameThrows(): void
    {
        $schema = new SqliteInformationSchema();
        $pdo = new \Test\Unit\Build\Migration\Support\DatabaseNamePdo($schema->pdo, '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Nelze určit jméno databáze');
        LiveSchemaStructureReader::read($pdo, null);
    }

    public function testUsesSelectDatabaseWhenNameOmitted(): void
    {
        $schema = new SqliteInformationSchema();
        $schema->addTable('najdisi', 'paper');
        $schema->addColumn('najdisi', 'paper', 'id', 'int', 'NO', null, '', 1, null, null);

        $pdo = new \Test\Unit\Build\Migration\Support\DatabaseNamePdo($schema->pdo, 'najdisi');
        $structure = LiveSchemaStructureReader::read($pdo);
        $this->assertTrue($structure->hasTable('paper'));
    }

    public function testIgnoresUnrelatedSchema(): void
    {
        $schema = new SqliteInformationSchema();
        $schema->addTable('other', 'secret');
        $schema->addTable('events', 'company');
        $schema->addColumn('events', 'company', 'id', 'int', 'NO');

        $structure = LiveSchemaStructureReader::read($schema->pdo, 'events');
        $this->assertTrue($structure->hasTable('company'));
        $this->assertFalse($structure->hasTable('secret'));
    }
}
