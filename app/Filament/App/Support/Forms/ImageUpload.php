<?php

namespace App\Filament\App\Support\Forms;

use App\Filament\App\Support\Tenant;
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

    /**
     * @param  string|null  $folder  within the company's own; null when the field sets its directory
     */
    public static function make(string $name, ?string $folder = null): FileUpload
    {
        return FileUpload::make($name)
            ->directory($folder === null ? null : fn (): string => 'companies/'.Tenant::company()->id.'/'.$folder)
            ->acceptedFileTypes(self::TYPES)
            ->preventFilePathTampering()
            ->disk('public')
            ->visibility('public');
    }
}
