<?php
declare(strict_types=1);

namespace Test\Unit\Events\CompanyYear;

use Events\Model\Entity\Company;
use PHPUnit\Framework\TestCase;

/** I0b (#247): název pro prezentaci – zobrazuje se, když je vyplněný, jinak jméno podle rejstříku. */
final class CompanyPresentedNameTest extends TestCase {

    public function testDisplayNameFallsBackToName(): void {
        $c = (new Company())->setName('DHL Solutions k.s.');
        $this->assertNull($c->getPresentedName());
        $this->assertSame('DHL Solutions k.s.', $c->getDisplayName());
    }

    public function testPresentedNameWins(): void {
        $c = (new Company())->setName('DHL Solutions k.s.')->setPresentedName(' DHL Supply Chain ');
        $this->assertSame('DHL Supply Chain', $c->getPresentedName());
        $this->assertSame('DHL Supply Chain', $c->getDisplayName());
        $this->assertSame('DHL Solutions k.s.', $c->getName());
    }

    public function testEmptyPresentedNameIsNull(): void {
        $c = (new Company())->setName('Firma')->setPresentedName('  ');
        $this->assertNull($c->getPresentedName());
        $this->assertSame('Firma', $c->getDisplayName());
        $this->assertNull((new Company())->setName('Firma')->setPresentedName(null)->getPresentedName());
    }
}
