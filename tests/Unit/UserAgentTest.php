<?php

namespace Tests\Unit;

use App\Support\UserAgent;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class UserAgentTest extends TestCase
{
    public const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
    public const IPAD = 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
    public const ANDROID_PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
    public const ANDROID_TABLET = 'Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    public const WINDOWS_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    public const WINDOWS_EDGE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0';
    public const MAC_SAFARI = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
    public const LINUX_FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0';
    public const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    #[DataProvider('agents')]
    public function test_it_detects_device_browser_and_os(string $ua, string $device, string $browser, string $os): void
    {
        $this->assertSame(
            ['device' => $device, 'browser' => $browser, 'os' => $os],
            UserAgent::parse($ua)
        );
    }

    public static function agents(): array
    {
        return [
            'iphone' => [self::IPHONE, 'mobile', 'Safari', 'iOS'],
            'ipad' => [self::IPAD, 'tablet', 'Safari', 'iOS'],
            'android handy' => [self::ANDROID_PHONE, 'mobile', 'Chrome', 'Android'],
            'android tablet' => [self::ANDROID_TABLET, 'tablet', 'Chrome', 'Android'],
            'windows chrome' => [self::WINDOWS_CHROME, 'desktop', 'Chrome', 'Windows'],
            'windows edge' => [self::WINDOWS_EDGE, 'desktop', 'Edge', 'Windows'],
            'mac safari' => [self::MAC_SAFARI, 'desktop', 'Safari', 'macOS'],
            'linux firefox' => [self::LINUX_FIREFOX, 'desktop', 'Firefox', 'Linux'],
        ];
    }

    public function test_unknown_agents_fall_back_to_defaults(): void
    {
        $this->assertSame(
            ['device' => 'desktop', 'browser' => 'Andere', 'os' => 'Andere'],
            UserAgent::parse('SomethingStrange/1.0')
        );
        $this->assertSame('desktop', UserAgent::parse(null)['device']);
    }

    #[DataProvider('bots')]
    public function test_bots_are_detected(?string $ua): void
    {
        $this->assertTrue(UserAgent::isBot($ua));
    }

    public static function bots(): array
    {
        return [
            'googlebot' => [self::GOOGLEBOT],
            'bing' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
            'facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'],
            'curl' => ['curl/8.4.0'],
            'headless chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 HeadlessChrome/120.0.0.0 Safari/537.36'],
            'leer' => [''],
            'null' => [null],
        ];
    }

    #[DataProvider('humans')]
    public function test_real_browsers_are_not_bots(string $ua): void
    {
        $this->assertFalse(UserAgent::isBot($ua));
    }

    public static function humans(): array
    {
        return array_map(fn ($ua) => [$ua], [
            self::IPHONE, self::IPAD, self::ANDROID_PHONE, self::ANDROID_TABLET,
            self::WINDOWS_CHROME, self::WINDOWS_EDGE, self::MAC_SAFARI, self::LINUX_FIREFOX,
        ]);
    }
}
