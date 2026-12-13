<?php

namespace App\Catalog;

use RuntimeException;

/**
 * The picture a seeded product gets when nobody has photographed it.
 *
 * The seed cannot ship photographs of products the shop does not own, and a stock photograph would be a lie
 * about what the buyer is looking at, so it draws one: a flat card carrying the SKU code and the word
 * PLACEHOLDER. The colour is derived from the code, so the same product always draws the same card and two
 * products never look alike, and the file is small enough that sixty of them are nothing.
 *
 * It is drawn at a quarter of the final size and scaled up, because the built-in bitmap font is thirteen
 * pixels tall and a code rendered at full size beside an eight hundred pixel card would be unreadable.
 */
final class PreviewProductImage
{
    public const SIZE = 800;

    /** Muted card colours: a placeholder should read as a placeholder, not as branding. */
    private const PALETTE = [[236, 238, 242], [233, 238, 235], [240, 236, 233], [235, 235, 243], [238, 240, 233]];

    public function png(string $code): string
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagepng')) {
            throw new RuntimeException('The preview catalogue draws its placeholder images with GD, which is not installed.');
        }
        $small = 200;
        $canvas = imagecreatetruecolor($small, $small);
        [$red, $green, $blue] = self::PALETTE[abs(crc32($code)) % count(self::PALETTE)];
        imagefilledrectangle($canvas, 0, 0, $small, $small, imagecolorallocate($canvas, $red, $green, $blue));
        imagefilledrectangle($canvas, 18, 18, $small - 18, $small - 18, imagecolorallocate($canvas, 255, 255, 255));
        $ink = imagecolorallocate($canvas, 62, 70, 84);
        $grey = imagecolorallocate($canvas, 138, 146, 158);
        $this->centred($canvas, $code, 5, 84, $ink);
        $this->centred($canvas, 'PLACEHOLDER', 5, 104, $grey);

        $image = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresized($image, $canvas, 0, 0, 0, 0, self::SIZE, self::SIZE, $small, $small);
        ob_start();
        imagepng($image, null, 9);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($canvas);
        if ($bytes === '') {
            throw new RuntimeException('The placeholder image could not be encoded.');
        }

        return $bytes;
    }

    /** @param resource|\GdImage $canvas */
    private function centred($canvas, string $text, int $font, int $top, int $colour): void
    {
        $width = imagefontwidth($font) * strlen($text);
        imagestring($canvas, $font, max(0, intdiv(imagesx($canvas) - $width, 2)), $top, $text, $colour);
    }
}
