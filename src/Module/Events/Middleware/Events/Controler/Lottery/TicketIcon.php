<?php

namespace Events\Middleware\Events\Controler\Lottery;

/**
 * B1 doplněk (10. 12. 2026): ikona „Moje vstupenka“ pro přidání na plochu – oranžový čtverec, bílý rámeček vstupenky a „VP“.
 * Kreslí GD (rozšíření je na serveru kvůli QR kódům).
 */
final class TicketIcon {

    public static function png(int $size): string {
        $img = imagecreatetruecolor($size, $size);
        $orange = imagecolorallocate($img, 0xe8, 0x59, 0x0c);
        $white = imagecolorallocate($img, 0xff, 0xff, 0xff);
        imagefilledrectangle($img, 0, 0, $size - 1, $size - 1, $orange);
        // rámeček vstupenky
        $m = (int) round($size * 0.16);
        $t = max(2, (int) round($size * 0.035));
        imagesetthickness($img, $t);
        imagerectangle($img, $m, (int) round($size * 0.26), $size - 1 - $m, (int) round($size * 0.74), $white);
        // text „VP“: vestavěné písmo 5 (9×15 px) zvětšené
        $small = imagecreatetruecolor(20, 16);
        $o2 = imagecolorallocate($small, 0xe8, 0x59, 0x0c);
        $w2 = imagecolorallocate($small, 0xff, 0xff, 0xff);
        imagefilledrectangle($small, 0, 0, 19, 15, $o2);
        imagestring($small, 5, 1, 0, 'VP', $w2);
        $tw = (int) round($size * 0.5);
        $th = (int) round($tw * 16 / 20);
        imagecopyresized($img, $small, (int) (($size - $tw) / 2), (int) (($size - $th) / 2), 0, 0, $tw, $th, 20, 16);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($small);
        imagedestroy($img);
        return $png;
    }
}
