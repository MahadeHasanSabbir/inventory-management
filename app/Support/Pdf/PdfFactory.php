<?php

namespace App\Support\Pdf;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Builds mPDF documents with the app's fonts and defaults (config/pdf.php).
 * Text in Bangla is detected per run of characters and set in Hind Siliguri.
 */
final class PdfFactory
{
    /**
     * @param  array<string, mixed>  $options  mPDF options for this document (format, margins, ...)
     */
    public static function make(array $options = []): Mpdf
    {
        $config = config('pdf');
        File::ensureDirectoryExists($config['temp_dir']);

        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();

        $mpdf = new Mpdf([
            'mode' => $config['mode'],
            'format' => $config['format'],
            'orientation' => $config['orientation'],
            'default_font' => $config['default_font'],
            'default_font_size' => $config['default_font_size'],
            'margin_left' => $config['margin_left'],
            'margin_right' => $config['margin_right'],
            'margin_top' => $config['margin_top'],
            'margin_bottom' => $config['margin_bottom'],
            'margin_header' => $config['margin_header'],
            'margin_footer' => $config['margin_footer'],
            'fontDir' => [...$defaults['fontDir'], $config['font_dir']],
            'fontdata' => [...$fonts['fontdata'], ...$config['font_data']],
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new BanglaLanguageToFont,
            'tempDir' => $config['temp_dir'],
            ...$options,
        ]);

        $mpdf->SetCreator((string) config('app.name'));

        return $mpdf;
    }

    /**
     * The finished document as a string.
     */
    public static function output(Mpdf $mpdf): string
    {
        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
