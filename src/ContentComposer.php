<?php

namespace WPLekhak\Laravel;

/** Builds the final HTML body: optional key-points box on top, FAQ at the end. */
final class ContentComposer
{
    private const LABELS = [
        'en' => ['summary' => 'Key points', 'faq' => 'Frequently asked questions'],
        'ne' => ['summary' => 'मुख्य बुँदाहरू', 'faq' => 'बारम्बार सोधिने प्रश्नहरू'],
    ];

    public static function compose(array $payload, bool $withSummary = true, bool $withFaq = true): string
    {
        $language = $payload['language'] ?? 'en';
        $html = '';

        if ($withSummary && ! empty($payload['summary'])) {
            $html .= self::summaryBox($payload['summary'], $language)."\n";
        }

        $html .= (string) ($payload['body_html'] ?? '');

        if ($withFaq && ! empty($payload['faq'])) {
            $html .= "\n".self::faq($payload['faq'], $language);
        }

        return $html;
    }

    public static function summaryBox(array $points, string $language = 'en'): string
    {
        $items = implode('', array_map(fn ($p) => '<li>'.e((string) $p).'</li>', $points));

        return '<div class="wplekhak-summary"><p><strong>'.e(self::label($language, 'summary')).'</strong></p><ul>'.$items.'</ul></div>';
    }

    public static function faq(array $faq, string $language = 'en'): string
    {
        $html = '<h2>'.e(self::label($language, 'faq')).'</h2>';

        foreach ($faq as $item) {
            if (empty($item['q']) || empty($item['a'])) {
                continue;
            }
            $html .= '<h3>'.e($item['q']).'</h3><p>'.e($item['a']).'</p>';
        }

        return $html;
    }

    private static function label(string $language, string $key): string
    {
        return (self::LABELS[$language] ?? self::LABELS['en'])[$key];
    }
}
