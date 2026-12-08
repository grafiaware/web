<?php
declare(strict_types=1);

namespace Test\Unit\Events\CompanyYear;

use Events\Service\Company\CompanyYearConfig;
use Events\Service\Company\CompanyYearRules;
use PHPUnit\Framework\TestCase;

/**
 * I0 (#181): pravidla ročníků firem bez DB – rok z verze, pořadí verzí (archive_ před kopií téhož roku), IČ, konfigurace.
 */
final class CompanyYearRulesTest extends TestCase {

    public function testYearOf(): void {
        $this->assertSame(2026, CompanyYearRules::yearOf('2026'));
        $this->assertSame(2025, CompanyYearRules::yearOf('archive_2025'));
        $this->assertNull(CompanyYearRules::yearOf('test'));
        $this->assertNull(CompanyYearRules::yearOf('archive_test'));
        $this->assertNull(CompanyYearRules::yearOf('20261'));
        $this->assertTrue(CompanyYearRules::isYearVersion('2027'));
        $this->assertFalse(CompanyYearRules::isYearVersion('test'));
    }

    public function testSortNewestFirstPrefersArchiveOriginalInSameYear(): void {
        $rows = [
            ['id' => 1, 'version_fk' => '2025'],
            ['id' => 2, 'version_fk' => 'test'],
            ['id' => 3, 'version_fk' => 'archive_2025'],
            ['id' => 4, 'version_fk' => '2026'],
            ['id' => 5, 'version_fk' => '2024'],
        ];
        $this->assertSame([4, 3, 1, 5], array_column(CompanyYearRules::sortNewestFirst($rows), 'id'));
    }

    public function testRegistrationNumber(): void {
        $this->assertSame('25012345', CompanyYearRules::normalizeRegistrationNumber(' 250 12 345 '));
        $this->assertNull(CompanyYearRules::normalizeRegistrationNumber('   '));
        $this->assertNull(CompanyYearRules::normalizeRegistrationNumber(null));
        $this->assertTrue(CompanyYearRules::isValidRegistrationNumber('00012345'));
        $this->assertTrue(CompanyYearRules::isValidRegistrationNumber('DE-123456789'));
        $this->assertFalse(CompanyYearRules::isValidRegistrationNumber('12/34'));
        $this->assertFalse(CompanyYearRules::isValidRegistrationNumber(str_repeat('1', 21)));
        $this->assertFalse(CompanyYearRules::isValidRegistrationNumber(''));
    }

    public function testConfig(): void {
        $this->assertSame('2027', CompanyYearConfig::fromArray(['current' => ' 2027 '])->current);
        $this->assertNull(CompanyYearConfig::fromArray([])->current);
        $this->assertNull(CompanyYearConfig::fromArray(['current' => ''])->current);
    }
}
