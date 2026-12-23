<?php

namespace App\Filament\App\Support\Forms;

use Filament\Forms\Components\FileUpload;

/**
 * One picture on the public disk. SVG is refused: it can carry scripts, which
 * would run on this site when the file is opened. Only a new upload or the
 * record's own saved file is accepted, so the browser can't name another
 * file (which would later be deleted as the "previous" picture).
 */
final class ImageUpload
{
    public const array TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public static function make(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->acceptedFileTypes(self::TYPES)
            ->preventFilePathTampering()
            ->disk('public')
            ->visibility('public');
    }
}
