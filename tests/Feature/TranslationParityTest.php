<?php

use Illuminate\Support\Arr;

/**
 * @return array<string, array{string}>
 */
function englishLangFiles(): array
{
    $files = [];

    foreach (glob(dirname(__DIR__, 2).'/lang/en/*.php') ?: [] as $path) {
        $files[basename($path, '.php')] = [basename($path, '.php')];
    }

    return $files;
}

/**
 * @return list<string>
 */
function langPlaceholders(mixed $value): array
{
    if (! is_string($value)) {
        return [];
    }

    preg_match_all('/:[A-Za-z_]+/', $value, $matches);

    $placeholders = array_values(array_unique($matches[0]));
    sort($placeholders);

    return $placeholders;
}

it('has a Bangla file with the same keys for every English lang file', function (string $file) {
    $bnPath = lang_path("bn/{$file}.php");

    expect(file_exists($bnPath))->toBeTrue("lang/bn/{$file}.php is missing");

    $en = Arr::dot(require lang_path("en/{$file}.php"));
    $bn = Arr::dot(require $bnPath);

    expect(array_keys(array_diff_key($en, $bn)))->toBe([], "Keys missing from lang/bn/{$file}.php")
        ->and(array_keys(array_diff_key($bn, $en)))->toBe([], "Keys in lang/bn/{$file}.php but not in lang/en/{$file}.php");
})->with(englishLangFiles());

it('keeps the same :placeholders in every Bangla string', function (string $file) {
    $bnPath = lang_path("bn/{$file}.php");

    expect(file_exists($bnPath))->toBeTrue("lang/bn/{$file}.php is missing");

    $en = Arr::dot(require lang_path("en/{$file}.php"));
    $bn = Arr::dot(require $bnPath);

    $mismatches = [];

    foreach ($en as $key => $value) {
        if (! array_key_exists($key, $bn)) {
            continue;
        }

        if (langPlaceholders($value) !== langPlaceholders($bn[$key])) {
            $mismatches[] = $key;
        }
    }

    expect($mismatches)->toBe([], "Placeholder mismatch in lang/bn/{$file}.php");
})->with(englishLangFiles());
