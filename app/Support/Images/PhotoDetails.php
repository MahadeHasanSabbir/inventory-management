<?php

namespace App\Support\Images;

/**
 * Takes out what a phone writes into a JPEG besides the picture: where and
 * when it was taken, with which phone, a preview of the uncropped photo. The
 * picture itself isn't touched, so nothing gets worse. How to turn it stays.
 */
final class PhotoDetails
{
    /**
     * The same picture without them; anything but a well-formed JPEG comes back as it was.
     */
    public static function strip(string $contents): string
    {
        if (! str_starts_with($contents, "\xFF\xD8")) {
            return $contents;
        }

        $kept = "\xFF\xD8".self::orientation(self::orientationOf($contents));
        $at = 2;
        $end = strlen($contents);

        while ($at + 4 <= $end && $contents[$at] === "\xFF") {
            $marker = ord($contents[$at + 1]);

            if ($marker === 0xFF) {
                $at++; // Padding.

                continue;
            }

            if ($marker === 0xD9) {
                return $kept."\xFF\xD9";
            }

            $length = 2 + unpack('n', $contents, $at + 2)[1];
            $segment = substr($contents, $at, $length);
            $at += $length;

            // The picture's own data follows, up to the next real marker.
            if ($marker === 0xDA) {
                $next = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $contents, $match, PREG_OFFSET_CAPTURE, $at) === 1 ? $match[0][1] : $end;
                $segment .= substr($contents, $at, $next - $at);
                $at = $next;
            }

            if (self::isPicture($marker, $segment)) {
                $kept .= $segment;
            }
        }

        // What follows the end of the picture (more photos, a video) is left out above. Without an end, it is no JPEG we know.
        return substr($contents, $at, 2) === "\xFF\xD9" ? $kept."\xFF\xD9" : $contents;
    }

    /**
     * A JPEG’s EXIF orientation: how to turn it to see it upright. 1 when it is already.
     */
    public static function orientationOf(string $contents): int
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data('data://image/jpeg;base64,'.base64_encode($contents)) : false;
        $orientation = $exif['Orientation'] ?? 1;

        return is_int($orientation) && $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /**
     * Whether a segment is needed to show the picture: no comments, and of the
     * application ones only JFIF, the colour profile and Adobe's colour note.
     */
    private static function isPicture(int $marker, string $segment): bool
    {
        return match (true) {
            $marker === 0xFE => false,
            $marker === 0xE2 => str_starts_with(substr($segment, 4), 'ICC_PROFILE'),
            $marker >= 0xE0 && $marker <= 0xEF => $marker === 0xE0 || $marker === 0xEE,
            default => true,
        };
    }

    /**
     * An EXIF segment with nothing but the orientation.
     */
    private static function orientation(int $orientation): string
    {
        if ($orientation === 1) {
            return '';
        }

        // Little-endian TIFF: one entry, 0x0112 (orientation), a short.
        $exif = "Exif\0\0II*\0".pack('VvvvVvvV', 8, 1, 0x0112, 3, 1, $orientation, 0, 0);

        return "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
    }
}
