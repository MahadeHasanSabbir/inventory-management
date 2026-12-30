<?php

namespace App\Support\Images;

use App\Models\ImageRendition;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Smaller WebP copies of uploaded pictures, so a shop on a phone doesn't load
 * the original. They sit next to it: "photo.jpg" → "photo-400.webp".
 */
final class ResponsiveImages
{
    public const string DISK = 'public';

    private const array WIDTHS = [400, 800, 1200];

    /** The copy for browsers and services that take just one picture. */
    private const int DEFAULT_WIDTH = 800;

    /** Decoding takes about 5 bytes a pixel, turning as much again (see MakeImageSizes); bigger pictures stay as they are. */
    private const int MAX_PIXELS = 25_000_000;

    private const int QUALITY = 80;

    /**
     * Widths by path, for the pictures looked up so far.
     *
     * @var array<string, list<int>>
     */
    private array $widths = [];

    /**
     * Make the copies of a picture and note which there are. The original
     * stays public, so what a phone noted in it (where it was taken) goes first.
     */
    public function make(string $path): void
    {
        $contents = self::disk()->get($path);

        if ($contents === null) {
            return;
        }

        $clean = PhotoDetails::strip($contents);

        if ($clean !== $contents) {
            self::disk()->put($path, $clean);
        }

        $image = $this->read($clean);

        if ($image === null) {
            return;
        }

        $original = imagesx($image);
        $widths = array_values(array_unique([
            ...array_filter(self::WIDTHS, fn (int $width): bool => $width < $original),
            min($original, max(self::WIDTHS)),
        ]));

        foreach ($widths as $width) {
            $copy = $width === $original ? $image : imagescale($image, $width);

            if ($copy === false) {
                return;
            }

            imagesavealpha($copy, true);
            ob_start();
            imagewebp($copy, null, self::QUALITY);
            self::disk()->put(self::copyPath($path, $width), (string) ob_get_clean());
        }

        ImageRendition::query()->updateOrCreate(['path' => $path], ['widths' => $widths]);
    }

    /**
     * Delete pictures with their copies.
     *
     * @param  list<string>  $paths
     */
    public function delete(array $paths): void
    {
        foreach (ImageRendition::query()->whereIn('path', $paths)->get() as $rendition) {
            self::disk()->delete(array_map(fn (int $width): string => self::copyPath($rendition->path, $width), $rendition->widths));
            $rendition->delete();
        }

        self::disk()->delete($paths);
    }

    /**
     * Look up many pictures at once, before data() is called for each.
     *
     * @param  iterable<string|null>  $paths
     */
    public function load(iterable $paths): void
    {
        $missing = collect($paths)->filter()->unique()->reject(fn (string $path): bool => isset($this->widths[$path]));

        if ($missing->isEmpty()) {
            return;
        }

        $this->widths += ImageRendition::query()->whereIn('path', $missing)->pluck('widths', 'path')->all()
            + $missing->mapWithKeys(fn (string $path): array => [$path => []])->all();
    }

    /**
     * What an <img> needs.
     *
     * @return array{url: string, srcset: string|null, alt: string}|null
     */
    public function data(?string $path, string $alt): ?array
    {
        if ($path === null) {
            return null;
        }

        $this->load([$path]);
        $widths = $this->widths[$path];
        $url = fn (int $width): string => self::disk()->url(self::copyPath($path, $width));

        if ($widths === []) {
            return ['url' => self::disk()->url($path), 'srcset' => null, 'alt' => $alt];
        }

        return [
            'url' => $url(max(array_filter($widths, fn (int $width): bool => $width <= self::DEFAULT_WIDTH) ?: [min($widths)])),
            'srcset' => implode(', ', array_map(fn (int $width): string => "{$url($width)} {$width}w", $widths)),
            'alt' => $alt,
        ];
    }

    private function read(string $contents): ?GdImage
    {
        $size = @getimagesizefromstring($contents);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);

        return $size[2] === IMAGETYPE_JPEG ? $this->upright($image, $contents) : $image;
    }

    /**
     * Phones store photos sideways and note how to turn them; WebP copies lose the note.
     */
    private function upright(GdImage $image, string $contents): GdImage
    {
        $degrees = match (PhotoDetails::orientationOf($contents)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $degrees === 0 ? $image : (imagerotate($image, $degrees, 0) ?: $image);
    }

    private static function copyPath(string $path, int $width): string
    {
        return preg_replace('/\.[^.\/]+$/', '', $path)."-{$width}.webp";
    }

    private static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
