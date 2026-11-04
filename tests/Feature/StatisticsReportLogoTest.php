<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class StatisticsReportLogoTest extends TestCase
{
    use RefreshDatabase;

    private function sentEmail(): Email
    {
        config(['mail.default' => 'array']);
        $this->travelTo(Carbon::parse('2026-11-01 06:00:00', 'Europe/Vienna'));

        $this->artisan('statistics:report')->assertSuccessful();

        /** @var ArrayTransport $transport */
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $messages = $transport->messages();
        $this->assertCount(1, $messages);

        return $messages[0]->getOriginalMessage();
    }

    public function test_the_logo_is_embedded_once_as_an_inline_png(): void
    {
        $email = $this->sentEmail();

        $attachments = $email->getAttachments();
        $this->assertCount(1, $attachments);

        $logo = $attachments[0];
        $this->assertSame('image', $logo->getMediaType());
        $this->assertSame('png', $logo->getMediaSubtype());
        $this->assertSame('inline', $logo->getPreparedHeaders()->getHeaderBody('Content-Disposition'));
        $this->assertSame(file_get_contents(resource_path('mail/fcg-villach-logo-minimal.png')), $logo->getBody());
    }

    public function test_the_html_references_the_embedded_logo_with_outlook_safe_markup(): void
    {
        $email = $this->sentEmail();
        $html = $email->getHtmlBody();

        // Symfony swaps "cid:fcg-logo" for the real Content-ID of the embedded part when the mail is sent.
        $this->assertSame('fcg-logo', $email->getAttachments()[0]->getFilename());
        $this->assertSame(1, preg_match('/<img src="cid:fcg-logo"[^>]*>/', $html, $match));
        $img = $match[0];
        // Outlook ignores CSS sizes, so the size must also be given as attributes.
        $this->assertStringContainsString('width="150"', $img);
        $this->assertStringContainsString('height="68"', $img);
        $this->assertStringContainsString('alt="FCG Villach"', $img);
        $this->assertStringContainsString('display: block', $img);
        $this->assertStringContainsString('border="0"', $img);
    }

    public function test_the_logo_is_a_small_png_with_the_right_ratio(): void
    {
        [$width, $height, $type] = getimagesize(resource_path('mail/fcg-villach-logo-minimal.png'));

        $this->assertSame(IMAGETYPE_PNG, $type);
        $this->assertSame(250, $width);
        $this->assertEqualsWithDelta(150 / 68, $width / $height, 0.02);
        $this->assertLessThan(100 * 1024, filesize(resource_path('mail/fcg-villach-logo-minimal.png')));
    }

    public function test_the_plain_text_part_has_no_image_and_the_footer_is_german(): void
    {
        $email = $this->sentEmail();

        $this->assertStringNotContainsString('<img', (string) $email->getTextBody());
        $this->assertStringContainsString('Alle Rechte vorbehalten', $email->getHtmlBody());
        $this->assertStringNotContainsString('All rights reserved', $email->getHtmlBody());
    }
}
