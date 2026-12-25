<?php

namespace Mail\TestMode;

/**
 * Úložiště zachycených zpráv: mimo public/ a se zákazem stažení, pokud leží pod document root.
 * Výchozí cesta je vedle logů webu (_www_na_logs/MailCapture).
 */
final class MailCapturePaths {

    public static function resolve(?string $configured = null): string {
        if ($configured !== null && $configured !== '') {
            $dir = $configured;
        } elseif (defined('PES_BOOTSTRAP_LOGS_BASE_PATH') && is_string(PES_BOOTSTRAP_LOGS_BASE_PATH) && PES_BOOTSTRAP_LOGS_BASE_PATH !== '') {
            $dir = rtrim(str_replace('\\', '/', PES_BOOTSTRAP_LOGS_BASE_PATH), '/') . '/MailCapture';
        } else {
            $dir = rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/') . '/_www_na_logs/MailCapture';
        }
        self::assertOutsidePublic($dir);
        return $dir;
    }

    public static function assertOutsidePublic(string $dir): void {
        $normalized = str_replace('\\', '/', $dir);
        $public = str_replace('\\', '/', dirname(__DIR__, 3) . '/public');
        $realDir = realpath($normalized) ?: $normalized;
        $realPublic = realpath($public) ?: $public;
        $realDir = rtrim(str_replace('\\', '/', $realDir), '/') . '/';
        $realPublic = rtrim(str_replace('\\', '/', $realPublic), '/') . '/';
        if (str_starts_with($realDir, $realPublic)) {
            throw new MailTestException('Úložiště zachycených e-mailů nesmí být pod public/.');
        }
    }
}
