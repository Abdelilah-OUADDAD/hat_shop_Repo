<?php

namespace Database\Seeders;

/** Generates simple local PNG placeholders with GD: seeding never touches the network. */
final class PlaceholderImage
{
    public static function png(string $hex, string $label, int $size = 800): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        $image = imagecreatetruecolor($size, $size);
        imagefilledrectangle($image, 0, 0, $size - 1, $size - 1, imagecolorallocate($image, $r, $g, $b));
        imagestring($image, 5, 24, 24, $label, imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);
        $data = (string) ob_get_clean();
        imagedestroy($image);

        return $data;
    }
}
