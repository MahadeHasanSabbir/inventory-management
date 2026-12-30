<?php

namespace App\Support\Pdf;

use Mpdf\Language\LanguageToFont;

/**
 * mPDF's language → font map, with Bangla set in Hind Siliguri
 * (mPDF's default, FreeSerif, mis-shapes many conjuncts).
 */
final class BanglaLanguageToFont extends LanguageToFont
{
    /**
     * @param  string  $llcc  language tag, e.g. "bn" or "bn-BD"
     * @param  bool  $adobeCJK
     * @return array{0: bool, 1: string}
     */
    public function getLanguageOptions($llcc, $adobeCJK): array
    {
        $language = strtolower(explode('-', (string) $llcc)[0]);

        if (in_array($language, ['bn', 'ben'], true)) {
            return [false, 'hindsiliguri'];
        }

        return parent::getLanguageOptions($llcc, $adobeCJK);
    }
}
