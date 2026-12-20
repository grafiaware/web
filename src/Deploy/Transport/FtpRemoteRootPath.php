<?php

declare(strict_types=1);

namespace Deploy\Transport;

/**
 * Normalizace a kandidáti pro FTP {@see ftp_chdir()} na remote root (doménová složka).
 *
 * {@see FtpTransport} po loginu volá chdir na remote root; další cesty jsou relativní k tomuto CWD.
 * Některé servery přijmou jen relativní jméno z login CWD, jiné jen absolutní cestu od FTP rootu/chrootu.
 * Dřívější trim leading `/` znemožňoval absolutní zápis v configu.
 */
final class FtpRemoteRootPath
{
    /**
     * Prázdný výsledek = zůstat v login CWD (config `.` nebo prázdný po normalizaci).
     *
     * @return list<string>
     */
    public static function chdirCandidates(string $configuredRoot, ?string $pwdAfterLogin = null): array
    {
        $raw = str_replace('\\', '/', trim($configuredRoot));
        if ($raw === '' || $raw === '.') {
            return [];
        }

        $wantsAbsolute = str_starts_with($raw, '/');
        $normalized = trim($raw, '/');
        if ($normalized === '') {
            return [];
        }

        $candidates = [];
        if ($wantsAbsolute) {
            $candidates[] = '/' . $normalized;
            $candidates[] = $normalized;
        } else {
            // Usual case: domain folder name relative to login CWD (e.g. revoluce.org).
            $candidates[] = $normalized;
            // Fallback: absolute from FTP root / chroot (some servers reject relative chdir).
            $candidates[] = '/' . $normalized;
        }

        if (is_string($pwdAfterLogin) && $pwdAfterLogin !== '') {
            $pwd = rtrim(str_replace('\\', '/', $pwdAfterLogin), '/');
            if ($pwd === '') {
                $pwd = '/';
            }
            $joined = $pwd === '/' ? '/' . $normalized : $pwd . '/' . $normalized;
            $candidates[] = $joined;
        }

        $seen = [];
        $unique = [];
        foreach ($candidates as $candidate) {
            if ($candidate === '' || isset($seen[$candidate])) {
                continue;
            }
            $seen[$candidate] = true;
            $unique[] = $candidate;
        }

        return $unique;
    }

    /**
     * Zobrazované jméno doménové složky (bez surrounding slashů).
     */
    public static function displayName(string $configuredRoot): string
    {
        $raw = str_replace('\\', '/', trim($configuredRoot));
        if ($raw === '' || $raw === '.') {
            return $raw === '.' ? '.' : '';
        }

        return trim($raw, '/') ?: $raw;
    }
}
