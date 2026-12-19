<?php

namespace CipiGui\Support;

/**
 * The languages of the panel.
 *
 * English is the source: a text in the pages is its own key. A language is
 * one JSON file — resources/lang/<code>.json, English text → translation —
 * and a text it does not have is shown in English. Each account chooses its
 * own in Settings; before signing in, the browser's is used when the panel
 * has it.
 */
final class Lang
{
    public const DEFAULT = 'en';

    /** Code => the language's own name. English first, then by name. */
    public const LOCALES = [
        'en' => 'English',
        'sq' => 'Shqip',
        'eu' => 'Euskara',
        'be' => 'Беларуская',
        'bs' => 'Bosanski',
        'bg' => 'Български',
        'ca' => 'Català',
        'hr' => 'Hrvatski',
        'cs' => 'Čeština',
        'da' => 'Dansk',
        'nl' => 'Nederlands',
        'et' => 'Eesti',
        'fi' => 'Suomi',
        'fr' => 'Français',
        'gl' => 'Galego',
        'de' => 'Deutsch',
        'el' => 'Ελληνικά',
        'hu' => 'Magyar',
        'is' => 'Íslenska',
        'ga' => 'Gaeilge',
        'it' => 'Italiano',
        'lv' => 'Latviešu',
        'lt' => 'Lietuvių',
        'lb' => 'Lëtzebuergesch',
        'mk' => 'Македонски',
        'mt' => 'Malti',
        'nb' => 'Norsk bokmål',
        'pl' => 'Polski',
        'pt' => 'Português',
        'ro' => 'Română',
        'ru' => 'Русский',
        'sr' => 'Српски',
        'sk' => 'Slovenčina',
        'sl' => 'Slovenščina',
        'es' => 'Español',
        'sv' => 'Svenska',
        'tr' => 'Türkçe',
        'uk' => 'Українська',
        'cy' => 'Cymraeg',
    ];

    /** @var array<string, array<string, string>> */
    private static array $loaded = [];

    public static function has(?string $locale): bool
    {
        return is_string($locale) && isset(self::LOCALES[$locale]);
    }

    /** The language of an account, of the browser, or English. */
    public static function resolve(?object $user, ?string $acceptLanguage = null): string
    {
        $own = $user?->locale ?? null;
        if (self::has($own)) {
            return $own;
        }
        // "it-IT,it;q=0.9,en;q=0.8" — the first the panel has, in the browser's order.
        foreach (explode(',', (string) $acceptLanguage) as $part) {
            $tag = strtolower(trim(explode(';', $part)[0]));
            $code = match (true) {
                $tag === 'no' || str_starts_with($tag, 'nn') || str_starts_with($tag, 'no-') => 'nb',
                default => explode('-', $tag)[0],
            };
            if (self::has($code)) {
                return $code;
            }
        }

        return self::DEFAULT;
    }

    public static function path(string $locale): string
    {
        return Theme::packageRoot().'/resources/lang/'.$locale.'.json';
    }

    /** English text → translation, for one language. English has none: a text is its own. @return array<string, string> */
    public static function messages(string $locale): array
    {
        if (! self::has($locale) || $locale === self::DEFAULT) {
            return [];
        }
        if (isset(self::$loaded[$locale])) {
            return self::$loaded[$locale];
        }
        $messages = [];
        $path = self::path($locale);
        if (is_readable($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
                if (is_string($key) && is_string($value) && $value !== '') {
                    $messages[$key] = $value;
                }
            }
        }

        return self::$loaded[$locale] = $messages;
    }

    /** A text in the language in use, with :name values put in. */
    public static function t(string $text, array $replace = [], ?string $locale = null): string
    {
        $line = self::messages($locale ?? app()->getLocale())[$text] ?? $text;
        foreach ($replace as $key => $value) {
            $line = str_replace(':'.$key, (string) $value, $line);
        }

        return $line;
    }

    /** @return list<array{code: string, name: string}> */
    public static function options(): array
    {
        $out = [];
        foreach (self::LOCALES as $code => $name) {
            $out[] = ['code' => $code, 'name' => $name];
        }

        return $out;
    }

    public static function flush(): void
    {
        self::$loaded = [];
    }
}
