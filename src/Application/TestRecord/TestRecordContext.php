<?php

namespace Application\TestRecord;

use Application\Feature\FeatureFlags;
use Psr\Http\Message\ServerRequestInterface;
use Site\ConfigurationCache;

/**
 * T3: přepínač, cookie průchodu, úložiště a scénáře záznamu testu na jednom místě.
 */
final class TestRecordContext {

    public const FEATURE = 'vp.zaznam-testu';
    /** Id průchodu (není tajné – jen spojuje požadavky jednoho telefonu s průchodem). */
    public const COOKIE = 'vp_test_run';
    public const COOKIE_TTL = 12 * 3600;
    public const STORAGE_FILE = 'sqlite/test/test_record.sqlite';

    private static ?TestRecordStorage $storage = null;
    private static ?bool $forceEnabled = null;

    public static function enabled(): bool {
        if (self::$forceEnabled !== null) {
            return self::$forceEnabled;
        }
        try {
            return FeatureFlags::fromConfiguration()->isEnabled(self::FEATURE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function runIdFromRequest(ServerRequestInterface $request): int {
        return self::runIdFromCookies($request->getCookieParams());
    }

    public static function runIdFromCookies(array $cookies): int {
        $v = (string) ($cookies[self::COOKIE] ?? '');
        return ctype_digit($v) ? (int) $v : 0;
    }

    public static function storage(): TestRecordStorage {
        if (self::$storage === null) {
            self::$storage = new TestRecordStorage(self::storagePath());
        }
        return self::$storage;
    }

    /**
     * Absolutní cesta k souboru úložiště v kořeni aplikace. Kořen se odvozuje z umístění této třídy,
     * protože PROJECT_PATH je na hostingu (projekt = kořen webu) jen "/" (Z11).
     */
    public static function storagePath(): string {
        return rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/') . '/' . self::STORAGE_FILE;
    }

    /** Pro testy. */
    public static function useStorage(?TestRecordStorage $storage): void {
        self::$storage = $storage;
    }

    /** Pro testy: null = podle konfigurace. */
    public static function forceEnabled(?bool $enabled): void {
        self::$forceEnabled = $enabled;
    }

    /**
     * Scénáře a jejich kroky z konfigurace site (Site\{Site}\ConfigurationTestRecord::scenarios()).
     *
     * @return array<string, array{title: string, steps: array<string, array{title: string, area?: string, paths?: list<string>, limit?: int}>}>
     */
    public static function scenarios(): array {
        try {
            return ConfigurationCache::testRecordScenarios();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Hlavička Set-Cookie (Path=/, SameSite=Lax; Secure na HTTPS). $runId 0 = smazat. */
    public static function cookieHeader(int $runId, bool $secure): string {
        $value = $runId > 0 ? (string) $runId : '';
        $maxAge = $runId > 0 ? self::COOKIE_TTL : 0;
        return self::COOKIE . '=' . $value . '; Path=/; Max-Age=' . $maxAge . '; SameSite=Lax' . ($secure ? '; Secure' : '');
    }
}
