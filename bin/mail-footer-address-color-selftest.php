<?php
declare(strict_types=1);

/**
 * Fußzeile: Ortszeile mit Klammerzusatz bleibt in einer Farbe.
 *
 * Usage: php bin/mail-footer-address-color-selftest.php
 */

function assertFooterColor(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);

final class AppearanceSettings
{
    public static function emailFontSizePx(): int
    {
        return 16;
    }

    public static function logoUrl(): string
    {
        return '';
    }

    public static function logoAlt(): string
    {
        return 'Logo';
    }
}

final class CompanySettings
{
    /** @return array<string, string> */
    public static function config(): array
    {
        return ['name' => 'Beispiel GmbH'];
    }

    public static function displayName(): string
    {
        return 'Beispiel GmbH';
    }
}

final class EmailLayoutSettings
{
    /** @return array<string, string> */
    public static function emailTheme(): array
    {
        return [
            'text' => '#1d2327',
            'surface' => '#ffffff',
            'body_bg' => '#f0f0f1',
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function resolvedHeader(array $context = []): array
    {
        return [
            'show_logo' => false,
            'title' => 'Beispiel GmbH',
            'subline' => '',
            'background_color' => '#4a4028',
            'text_color' => '#ffffff',
            'subline_color' => '#ffffff',
            'link_color' => '#b8860b',
            'logo_url' => '',
            'logo_alt' => 'Logo',
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function resolvedFooter(array $context = [], ?array $cfg = null): array
    {
        return self::sampleFooter();
    }

    /** @return array<string, mixed> */
    public static function sampleFooter(): array
    {
        return [
            'opening_greeting' => '',
            'thanks_line' => '',
            'salutation' => '',
            'signature' => '',
            'signature_text_color' => '#1d2327',
            'surface_color' => '#ffffff',
            'show_company_block' => true,
            'company_name' => 'Beispiel GmbH',
            'street' => 'Beispielweg 1',
            'postal' => '12345',
            'city' => 'Musterstadt (Beispiel)',
            'website' => 'https://example.test',
            'extra_text' => '',
            'show_legal_links' => true,
            'legal_links' => [
                ['label' => 'Impressum', 'url' => 'https://example.test/impressum'],
            ],
            'show_social_links' => false,
            'social_links' => [],
            'bar_background_color' => '#4a4028',
            'bar_text_color' => '#ffffff',
            'bar_text_muted' => '#dddddd',
            'bar_border_color' => '#3e3622',
            'link_color' => '#b8860b',
        ];
    }
}

require $root . '/src/Mail/CalendarEmailTokens.php';
require $root . '/src/Mail/CalendarEmailLayout.php';

$footer = EmailLayoutSettings::sampleFooter();
$html = CalendarEmailLayout::renderPostMessage('<p>Einladung</p>', $footer);
$preview = CalendarEmailLayout::settingsFooterPreview();

assertFooterColor(str_contains($html, 'format-detection" content="address=no"'), 'Adresserkennung ist abgeschaltet');
assertFooterColor(str_contains($html, 'a[x-apple-data-detectors]'), 'Apple-Detector-Links erben die Textfarbe');
assertFooterColor(str_contains($html, 'class="dg-email-footer"'), 'Fußzeile hat die Farbklasse');
assertFooterColor(
    str_contains($html, '<span style="color:#ffffff;text-decoration:none;">12345 Musterstadt (Beispiel)</span>'),
    'Ortszeile inklusive schließender Klammer steht in einem weißen Span'
);
assertFooterColor(
    !preg_match('/Musterstadt \(Beispiel<\/span>\)/', $html),
    'Schließende Klammer liegt nicht außerhalb des Spans'
);
assertFooterColor(
    str_contains($html, 'style="color:#b8860b;text-decoration:none;">https://example.test</a>'),
    'Website-Link behält die Linkfarbe'
);
assertFooterColor(
    str_contains($html, 'style="color:#b8860b;text-decoration:none;">Impressum</a>'),
    'Impressum-Link behält die Linkfarbe'
);
assertFooterColor(
    str_contains($preview, 'Musterstadt (Beispiel)</span>'),
    'Einstellungsvorschau zeigt dieselbe geklammerte Ortszeile'
);

$outDir = '/opt/cursor/artifacts';
if (is_dir($outDir) && is_writable($outDir)) {
    file_put_contents($outDir . '/invite-footer-after.html', $html);
    echo "OK: HTML nach /opt/cursor/artifacts/invite-footer-after.html geschrieben\n";
}

echo "Fußzeilen-Farbtest bestanden.\n";
