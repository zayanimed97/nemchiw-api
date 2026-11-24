<?php

namespace Modules\Organisers\Support;

use Imagick;
use Throwable;

/**
 * A 64-bit difference hash: the picture shrunk to 9×8 in grey, one bit per neighbour pair (is the
 * left one brighter?). Two photos or scans of the same paper land a few bits apart; different
 * papers land far apart. A PDF is hashed from its first page.
 */
final class DHash
{
    public static function fromFile(string $path, string $mime): ?string
    {
        try {
            $bytes = $mime === 'application/pdf' ? self::pdfFirstPage($path) : (string) file_get_contents($path);
            $image = $bytes === null ? false : @imagecreatefromstring($bytes);
        } catch (Throwable) {
            return null;
        }
        if ($image === false) {
            return null;
        }
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= self::grey($small, $x, $y) > self::grey($small, $x + 1, $y) ? '1' : '0';
            }
        }
        $hex = '';
        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex((int) bindec($nibble));
        }

        return $hex;
    }

    public static function distance(?string $a, ?string $b): int
    {
        if ($a === null || $b === null) {
            return 64;
        }
        $distance = 0;
        for ($i = 0; $i < 16; $i++) {
            $distance += substr_count(decbin(hexdec($a[$i]) ^ hexdec($b[$i])), '1');
        }

        return $distance;
    }

    private static function grey(\GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);

        return 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
    }

    private static function pdfFirstPage(string $path): ?string
    {
        if (! class_exists(Imagick::class)) {
            return null;
        }
        $pdf = new Imagick;
        $pdf->setResolution(72, 72);
        $pdf->readImage($path.'[0]');
        $pdf->setImageFormat('png');

        return $pdf->getImageBlob();
    }
}
