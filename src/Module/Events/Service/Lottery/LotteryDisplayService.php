<?php

namespace Events\Service\Lottery;

use Events\Model\Dao\Lottery\LotteryDao;

/**
 * B1 (#234, krok 4): promítání losování přes odkaz s tajným klíčem (docs/vp/zadani/B1.md).
 *
 * Klíč = 32 náhodných bajtů (base64url), v DB jen SHA-256 hash v lottery.display_key_hash. Nový klíč zneplatní starý
 * odkaz. Stránka promítání se každé 2–3 s ptá na state(); překreslí se jen při změně čísla 'v'.
 */
class LotteryDisplayService {

    public function __construct(
            private LotteryDao $lotteryDao,
            private LotteryDrawService $draws) {
    }

    /** Vygeneruje nový klíč (vrátí ho jen teď – v DB zůstane hash). Null = losování neexistuje. */
    public function issueKey(int $lotteryId): ?string {
        $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $n = $this->lotteryDao->exec("UPDATE lottery SET display_key_hash = :h WHERE id = :id",
            ['h' => self::hash($key), 'id' => $lotteryId]);
        if ($n === 0 && $this->lotteryDao->row("SELECT id FROM lottery WHERE id = :id", ['id' => $lotteryId]) === null) {
            return null;
        }
        return $key;
    }

    /** Zruší odkaz na promítání. */
    public function revokeKey(int $lotteryId): void {
        $this->lotteryDao->exec("UPDATE lottery SET display_key_hash = NULL WHERE id = :id", ['id' => $lotteryId]);
    }

    public function hasKey(int $lotteryId): bool {
        return $this->lotteryDao->row("SELECT id FROM lottery WHERE id = :id AND display_key_hash IS NOT NULL", ['id' => $lotteryId]) !== null;
    }

    /** Losování podle klíče z odkazu; null = neplatný nebo zrušený odkaz. */
    public function lotteryByKey(string $key): ?array {
        if (!preg_match('~^[A-Za-z0-9_-]{40,60}$~', $key)) {
            return null;
        }
        return $this->lotteryDao->row("SELECT * FROM lottery WHERE display_key_hash = :h", ['h' => self::hash($key)]);
    }

    /**
     * Malý stav pro promítání: v = číslo změny (nové losování, propadnutí), poslední platný výherce a cena.
     *
     * @return array{v: string, lottery: string, winner: ?array{name: string, prize: string, round: string, kind: string}, count: int}
     */
    public function state(array $lottery): array {
        $id = (int) $lottery['id'];
        $agg = $this->lotteryDao->row("SELECT COALESCE(MAX(id), 0) AS max_id, COUNT(*) AS cnt,
                COALESCE(SUM(CASE WHEN status = 'forfeited' THEN 1 ELSE 0 END), 0) AS forfeited
            FROM lottery_winner WHERE lottery_id_fk = :l", ['l' => $id]);
        $last = $this->lotteryDao->row("SELECT id FROM lottery_winner WHERE lottery_id_fk = :l AND status <> 'forfeited'
            ORDER BY id DESC LIMIT 1", ['l' => $id]);
        $winner = null;
        if ($last !== null) {
            $w = $this->draws->winner((int) $last['id']);
            if ($w !== null) {
                $round = $w['round_id_fk'] !== null
                    ? $this->lotteryDao->row("SELECT draw_at FROM lottery_round WHERE id = :r", ['r' => (int) $w['round_id_fk']]) : null;
                $winner = ['name' => (string) $w['display_name'], 'prize' => (string) $w['prize_name'],
                    'round' => $round !== null ? (new \DateTimeImmutable($round['draw_at']))->format('G:i') : '',
                    // D2: druh losování (jen se zapnutou hrou stánků)
                    'kind' => \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled(LotteryService::FEATURE_GAME)
                        ? LotteryService::kindLabel($w['round_kind'] ?? LotteryService::KIND_VISITORS) : ''];
            }
        }
        return [
            'v' => $agg['max_id'] . '-' . $agg['forfeited'],
            'lottery' => (string) $lottery['name'],
            'winner' => $winner,
            'count' => (int) $agg['cnt'] - (int) $agg['forfeited'],
        ];
    }

    private static function hash(string $key): string {
        return hash('sha256', $key);
    }
}
