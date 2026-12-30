<?php

namespace App\Filament\App\Support\Forms;

use App\Support\Localization\Locales;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;

/**
 * One input per supported language for a translatable JSON attribute
 * (`name.en`, `name.bn`, ...). The fallback language is the required one.
 */
final class TranslatableInput
{
    public static function make(string $attribute, string $label, bool $required = true, bool $multiline = false, int $maxLength = 255): Fieldset
    {
        $fallback = config('app.fallback_locale');
        $fields = [];

        foreach (Locales::options() as $locale => $language) {
            $field = $multiline
                ? Textarea::make("{$attribute}.{$locale}")->rows(3)
                : TextInput::make("{$attribute}.{$locale}");

            $fields[] = $field
                ->label($language)
                ->maxLength($maxLength)
                ->required($required && $locale === $fallback);
        }

        return Fieldset::make($label)
            ->columns(['default' => 1, 'md' => 2])
            ->schema($fields)
            ->columnSpanFull();
    }
}
