<?php
namespace Test\Unit\Access\User;

use Access\User\UserInitials;
use PHPUnit\Framework\TestCase;

/** A11 (#107): iniciály a barva kolečka panelu „Můj účet“. */
class UserInitialsTest extends TestCase {

    public function testInitials(): void {
        $this->assertSame('JN', UserInitials::initials('Jan Novák'));
        $this->assertSame('EA', UserInitials::initials('events_admin'));
        $this->assertSame('ŠČ', UserInitials::initials('šárka čížková'), 'diakritika, velká písmena');
        $this->assertSame('JMN', UserInitials::initials('Jana Marie Nová'));
        $this->assertSame('ABC', UserInitials::initials('a b c d'), 'nejvýš 3 písmena');
        $this->assertSame('AB', UserInitials::initials('  a__b  '), 'víc oddělovačů za sebou');
        $this->assertSame('P', UserInitials::initials('petr'));
        $this->assertSame('', UserInitials::initials(''));
        $this->assertSame('', UserInitials::initials(null));
        $this->assertSame('', UserInitials::initials(' _ '));
    }

    public function testColorIsStableAndFromPalette(): void {
        $this->assertSame(UserInitials::color('events_admin'), UserInitials::color('events_admin'));
        $this->assertContains(UserInitials::color('events_admin'), UserInitials::COLORS);
        $this->assertSame('grey', UserInitials::color(''));
        $this->assertSame('grey', UserInitials::color(null));
    }
}
