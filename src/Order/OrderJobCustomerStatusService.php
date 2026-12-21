<?php
declare(strict_types=1);

/**
 * Öffentliche Seite Kundenstand.
 * Zeigt nur Bezeichnung, Stand und Termin. Kein Login, keine Kosten, keine Namen.
 */
final class OrderJobCustomerStatusService
{
    public const CLOSED_MESSAGE = 'Dieser Link ist ungültig oder nicht mehr gültig.';

    public static function moduleOn(): bool
    {
        return OrderJobCustomerTokenService::moduleOn();
    }

    public static function publicPath(string $plain): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            return '/kundenstand';
        }

        return '/kundenstand?token=' . rawurlencode($plain);
    }

    public static function publicUrl(string $plain): string
    {
        $path = self::publicPath($plain);
        $base = '';
        try {
            $base = rtrim(App::publicBaseUrl(), '/');
        } catch (Throwable) {
            $base = '';
        }

        return $base !== '' ? $base . $path : $path;
    }

    /**
     * Freigegebene Felder zu einem gültigen Schlüssel.
     * Ausgeschalteter Baustein, Ablauf und Widerruf liefern nichts.
     *
     * @return array{
     *   title: string,
     *   status_label: string,
     *   due_label: string,
     *   appointments: list<string>
     * }|null
     */
    public static function viewForPlainToken(string $plain): ?array
    {
        if (!self::moduleOn()) {
            return null;
        }

        $jobId = OrderJobCustomerTokenService::jobIdForPlainToken($plain);
        if ($jobId === null) {
            return null;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }

        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        $root = $rootId > 0 ? OrderJobRepository::findVoucher($rootId) : null;

        $title = trim((string) ($job['title'] ?? ''));
        if ($title === '' && is_array($root)) {
            $title = trim((string) ($root['description'] ?? ''));
        }
        if ($title === '') {
            $title = 'Auftrag';
        }

        $statusLabel = OrderJobService::catalogStatusLabel((string) ($job['fulfillment_status'] ?? ''));
        if ($statusLabel === '') {
            $statusLabel = '—';
        }

        $due = OrderJobService::effectiveDueDate(
            (string) ($job['due_date'] ?? ''),
            is_array($root) ? (string) ($root['delivery_date'] ?? '') : ''
        );

        return [
            'title' => $title,
            'status_label' => $statusLabel,
            'due_label' => self::formatDay($due),
            'appointments' => self::appointmentLabels($jobId),
        ];
    }

    /**
     * Rendert die öffentliche Seite und beendet den Request.
     * Der Wartungsmodus wird vorher in der Route geprüft.
     */
    public static function sendPublicPage(string $plain): never
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');

        $company = '';
        try {
            $company = CompanySettings::displayName();
        } catch (Throwable) {
            $company = '';
        }

        $view = self::viewForPlainToken($plain);
        if ($view === null) {
            http_response_code(404);
            View::render('public/kundenstand', [
                'customerStatusOpen' => false,
                'customerStatusCompany' => $company,
                'customerStatus' => null,
            ]);
            exit;
        }

        View::render('public/kundenstand', [
            'customerStatusOpen' => true,
            'customerStatusCompany' => $company,
            'customerStatus' => $view,
        ]);
        exit;
    }

    /**
     * Termine nur als Zeit. Namen der Mitarbeitenden bleiben weg.
     * Ohne Baustein Einsatz keine Kalenderzeile.
     *
     * @return list<string>
     */
    private static function appointmentLabels(int $jobId): array
    {
        if ($jobId < 1 || !OrderJobDispatchService::moduleOn()) {
            return [];
        }

        try {
            $rows = OrderJobDispatchService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $slot = trim((string) ($row['slot_label'] ?? ''));
            if ($slot === '' || $slot === '—') {
                continue;
            }
            $out[] = $slot;
        }

        return $out;
    }

    private static function formatDay(string $iso): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $match) !== 1) {
            return '';
        }

        return $match[3] . '.' . $match[2] . '.' . $match[1];
    }
}
