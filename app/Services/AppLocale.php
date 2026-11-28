<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * The interface languages the application ships translations for.
 */
class AppLocale
{
    public const TRADITIONAL_CHINESE = 'zh_TW';

    public const ENGLISH = 'en';

    public const DEFAULT = self::TRADITIONAL_CHINESE;

    /** @var array<string, string> Labels stay in their own language so people can find theirs. */
    public const LABELS = [
        self::TRADITIONAL_CHINESE => '繁體中文',
        self::ENGLISH => 'English',
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::LABELS);
    }

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::LABELS);
    }

    public static function normalize(mixed $locale): string
    {
        return self::isSupported($locale) ? $locale : self::DEFAULT;
    }

    /**
     * Picks the best supported language from the browser's Accept-Language header.
     */
    public static function fromRequest(Request $request): string
    {
        if ($request->headers->get('Accept-Language') === null) {
            return self::DEFAULT;
        }

        return self::normalize($request->getPreferredLanguage(self::codes()));
    }

    /**
     * The value for the HTML lang attribute.
     */
    public static function htmlLang(?string $locale = null): string
    {
        return match ($locale ?? app()->getLocale()) {
            self::ENGLISH => 'en',
            default => 'zh-Hant-TW',
        };
    }
}
