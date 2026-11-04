<?php

namespace App\Support;

class UserAgent
{
    private const BOTS = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|facebot|whatsapp|telegram|embedly|preview|headless|lighthouse|pagespeed|gtmetrix|curl|wget|python|httpclient|monitor|uptime|pingdom|ahrefs|semrush|mj12|bytespider|gptbot|claude|ccbot|axios|go-http|java\//i';

    public static function isBot(?string $userAgent): bool
    {
        $userAgent = trim((string) $userAgent);

        return $userAgent === '' || preg_match(self::BOTS, $userAgent) === 1;
    }

    /**
     * @return array{device: string, browser: string, os: string}
     */
    public static function parse(?string $userAgent): array
    {
        $ua = (string) $userAgent;

        return [
            'device' => self::device($ua),
            'browser' => self::browser($ua),
            'os' => self::os($ua),
        ];
    }

    private static function device(string $ua): string
    {
        if (preg_match('/ipad|tablet|kindle|silk|playbook|android(?!.*mobile)/i', $ua)) {
            return 'tablet';
        }

        if (preg_match('/mobi|iphone|ipod|android|windows phone|blackberry|opera mini/i', $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/edg(e|a|ios)?\//i', $ua) => 'Edge',
            (bool) preg_match('/opr\/|opera/i', $ua) => 'Opera',
            (bool) preg_match('/samsungbrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/firefox|fxios/i', $ua) => 'Firefox',
            (bool) preg_match('/chrome|crios|chromium/i', $ua) => 'Chrome',
            (bool) preg_match('/safari/i', $ua) => 'Safari',
            (bool) preg_match('/msie|trident/i', $ua) => 'Internet Explorer',
            default => 'Andere',
        };
    }

    private static function os(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/windows/i', $ua) => 'Windows',
            (bool) preg_match('/iphone|ipad|ipod/i', $ua) => 'iOS',
            (bool) preg_match('/android/i', $ua) => 'Android',
            (bool) preg_match('/cros/i', $ua) => 'ChromeOS',
            (bool) preg_match('/macintosh|mac os x/i', $ua) => 'macOS',
            (bool) preg_match('/linux|x11/i', $ua) => 'Linux',
            default => 'Andere',
        };
    }
}
