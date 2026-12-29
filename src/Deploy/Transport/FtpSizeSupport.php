<?php

declare(strict_types=1);

namespace Deploy\Transport;

use Deploy\Exception\DeployConnectionException;

/**
 * Zjištění, zda FTP server podporuje příkaz SIZE.
 */
final class FtpSizeSupport
{
    /**
     * @param list<string>|false|null $sizeReply odpověď na zkušební SIZE
     * @param list<string>|false|null $featReply odpověď na FEAT
     */
    public static function isSupported(array|false|null $sizeReply, array|false|null $featReply = null): bool
    {
        $code = self::replyCode($sizeReply);

        if ($code === 213) {
            return true;
        }
        // 500 neznámý příkaz, 501 chybná syntaxe, 502 neimplementováno, 504 nepodporovaný parametr
        if ($code !== null && $code >= 500 && $code <= 504) {
            return false;
        }
        // 550 = příkaz server zná, jen soubor chybí nebo není přístupný
        if ($code === 550) {
            return true;
        }

        // Bez odpovědi nebo při dočasné chybě (4xx) kontrolu nevypínáme.
        if ($code === null || ($code >= 400 && $code < 500)) {
            return true;
        }

        // Jiná nejednoznačná odpověď: rozhodne FEAT.

        return self::featAdvertisesSize($featReply);
    }

    /**
     * Vyhodnotí odpověď na SIZE. Jen 550 znamená chybějící soubor; jiná odpověď je chyba spojení.
     *
     * @param list<string>|false|null $reply
     * @throws DeployConnectionException
     */
    public static function parseSize(array|false|null $reply): ?int
    {
        $code = self::replyCode($reply);
        if ($code === 213 && is_array($reply) && preg_match('/^213\s+(\d+)\s*$/', (string) end($reply), $m) === 1) {
            return (int) $m[1];
        }
        if ($code === 550) {
            return null;
        }

        $text = is_array($reply) && $reply !== [] ? implode(' ', $reply) : 'bez odpovědi';
        throw new DeployConnectionException("Velikost souboru na serveru nelze zjistit ({$text}).");
    }

    /**
     * @param list<string>|false|null $featReply
     */
    public static function featAdvertisesSize(array|false|null $featReply): bool
    {
        if (!is_array($featReply)) {
            return false;
        }
        foreach ($featReply as $line) {
            if (preg_match('/^\s+SIZE\b/i', (string) $line) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string>|false|null $reply
     */
    private static function replyCode(array|false|null $reply): ?int
    {
        if (!is_array($reply) || $reply === []) {
            return null;
        }
        $last = (string) end($reply);

        return preg_match('/^(\d{3})(?:\s|$)/', $last, $m) === 1 ? (int) $m[1] : null;
    }
}
