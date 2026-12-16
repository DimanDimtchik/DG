<?php
declare(strict_types=1);

/**
 * Support-Ansicht-URL für die KDV-Kundenakte (Betreiber).
 *
 * Reihenfolge: Kunden-Override (notes JSON) → KDV-Einstellung → Platzhalter-Default.
 * Live-Streaming ist optional; Button + URL reichen.
 */
final class KdvSupportViewService
{
    public const DEFAULT_URL = '/app?page=support-zuschauen';
    public const CONFIG_KEY = 'support_view_url';
    public const NOTES_KEY = 'support_view_url';

    /**
     * @param array<string, mixed>|null $customer
     * @return array{url: string, source: string}
     */
    public static function buildForCustomer(?array $customer): array
    {
        $fromCustomer = self::urlFromCustomerNotes($customer);
        if ($fromCustomer !== '') {
            return ['url' => $fromCustomer, 'source' => 'customer'];
        }

        $fromConfig = self::normalizeUrl(self::configValue());
        if ($fromConfig !== '') {
            return ['url' => $fromConfig, 'source' => 'config'];
        }

        return ['url' => self::DEFAULT_URL, 'source' => 'default'];
    }

    public static function resolveUrl(?array $customer = null): string
    {
        return self::buildForCustomer($customer)['url'];
    }

    /**
     * Erlaubt relative App-Pfade oder http(s)-URLs.
     */
    public static function normalizeUrl(string $raw): string
    {
        $url = trim($raw);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '/')) {
            // Nur App-Pfad, kein Schema-Smuggling
            if (str_contains($url, '://') || str_starts_with($url, '//')) {
                return '';
            }

            return $url;
        }
        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        return '';
    }

    /**
     * @param array<string, mixed>|null $customer
     */
    private static function urlFromCustomerNotes(?array $customer): string
    {
        if ($customer === null) {
            return '';
        }
        $notesRaw = trim((string) ($customer['notes'] ?? ''));
        if ($notesRaw === '' || $notesRaw[0] !== '{') {
            return '';
        }
        $decoded = json_decode($notesRaw, true);
        if (!is_array($decoded)) {
            return '';
        }
        $raw = trim((string) ($decoded[self::NOTES_KEY] ?? ''));

        return self::normalizeUrl($raw);
    }

    private static function configValue(): string
    {
        if (!class_exists('KdvConfig')) {
            return '';
        }

        return KdvConfig::get(self::CONFIG_KEY, '');
    }
}
