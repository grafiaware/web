<?php
declare(strict_types=1);

namespace Test\Unit\Mail\TestMode;

use Mail\TestMode\MailTestConfig;
use PHPUnit\Framework\TestCase;

final class MailTestConfigTest extends TestCase
{
    public function testMissingFileMeansDisabled(): void
    {
        $config = MailTestConfig::fromLocalFile(sys_get_temp_dir() . '/missing-mail-test-' . bin2hex(random_bytes(4)) . '.php');
        $this->assertFalse($config->isEnabled());
    }

    public function testExampleDefaultsStayOffWhenEnabledFalse(): void
    {
        $config = MailTestConfig::fromArray(['enabled' => false, 'mode' => 'rewrite-c', 'fixedTo' => 'webtest@digikurzy.cz']);
        $this->assertFalse($config->isEnabled());
        $this->assertFalse($config->isRewrite());
    }
}
