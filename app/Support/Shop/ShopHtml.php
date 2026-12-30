<?php

namespace App\Support\Shop;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans the text of shop pages before it is stored. Shops print it as it is,
 * so only plain formatting stays: no scripts, styles, classes, frames or forms.
 */
final class ShopHtml
{
    private const array ELEMENTS = [
        'h1', 'h2', 'h3', 'h4', 'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup',
        'ul', 'ol', 'li', 'blockquote', 'code', 'pre',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ];

    /** Longer input would be cut off by the sanitizer. */
    private const int MAX_LENGTH = 1_000_000;

    public static function clean(string $html): string
    {
        $config = new HtmlSanitizerConfig;

        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        // Their text stays, the tag goes. (Anything not named is removed with its text.)
        foreach (['div', 'span', 'font', 'section', 'article'] as $element) {
            $config = $config->blockElement($element);
        }

        $config = $config
            ->allowElement('a', ['href', 'title'])
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->withMaxInputLength(self::MAX_LENGTH);

        return trim((new HtmlSanitizer($config))->sanitize($html));
    }
}
