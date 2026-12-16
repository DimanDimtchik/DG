<?php
declare(strict_types=1);

/**
 * Orchestriert Lizenz-Zuweisung und Sperre/Entsperre für KDV-SaaS-Kunden.
 */
final class KdvLicenseService
{
    /** @var callable|null fn(int $id): ?array */
    private static $findCustomerForTests = null;

    /** @var callable|null fn(int $id, string $key, ?int $remoteId): void */
    private static $setLicenseForTests = null;

    /**
     * Offline-Selftest: Kundenlookup / setLicense ohne echte DB.
     *
     * @param callable|null $findCustomer fn(int): ?array
     * @param callable|null $setLicense fn(int, string, ?int): void
     */
    public static function useCustomerHooksForTests(?callable $findCustomer, ?callable $setLicense = null): void
    {
        self::$findCustomerForTests = $findCustomer;
        self::$setLicenseForTests = $setLicense;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findCustomer(int $customerId): ?array
    {
        if (self::$findCustomerForTests !== null) {
            /** @var array<string, mixed>|null $row */
            $row = (self::$findCustomerForTests)($customerId);
            return $row;
        }
        return KdvCustomerRepository::findById($customerId);
    }

    private static function persistLicense(int $customerId, string $licenseKey, ?int $remoteId): void
    {
        if (self::$setLicenseForTests !== null) {
            (self::$setLicenseForTests)($customerId, $licenseKey, $remoteId);
            return;
        }
        KdvCustomerRepository::setLicense($customerId, $licenseKey, $remoteId);
    }

    /**
     * Erzeugt einen neuen Key am Lizenzserver und speichert ihn in der Akte.
     *
     * @return array{ok: bool, license_key?: string, error?: string}
     */
    public static function issueNew(int $customerId, ?string $validTo = null): array
    {
        $customer = self::findCustomer($customerId);
        if ($customer === null) {
            return ['ok' => false, 'error' => 'SaaS-Kunde nicht gefunden.'];
        }
        $plan = match ((string) ($customer['tariff'] ?? 'basic')) {
            'enterprise' => 'enterprise',
            'business' => 'business',
            default => 'starter',
        };
        $note = 'KDV #' . $customerId . ' ' . ($customer['company_name'] ?? '');
        $res = KdvLicenseClient::createLicense(
            (string) $customer['domain'],
            $plan,
            $validTo,
            $note
        );
        if (!$res['ok'] || ($res['license_key'] ?? '') === '') {
            return ['ok' => false, 'error' => $res['error'] ?? 'Lizenz konnte nicht angelegt werden.'];
        }
        self::persistLicense($customerId, $res['license_key'], $res['id'] ?? null);
        return ['ok' => true, 'license_key' => $res['license_key']];
    }

    /**
     * Bestehenden Key der Akte zuweisen (optional am Lizenzserver anlegen/finden).
     *
     * @return array{ok: bool, error?: string}
     */
    public static function assignExisting(int $customerId, string $licenseKey, bool $ensureOnServer = true): array
    {
        $customer = self::findCustomer($customerId);
        if ($customer === null) {
            return ['ok' => false, 'error' => 'SaaS-Kunde nicht gefunden.'];
        }
        $licenseKey = strtoupper(trim($licenseKey));
        if ($licenseKey === '' || !preg_match('/^GS-[A-Z0-9]{4}(-[A-Z0-9]{4}){3}$/', $licenseKey)) {
            return ['ok' => false, 'error' => 'Lizenzschlüssel ungültig (Format GS-XXXX-XXXX-XXXX-XXXX).'];
        }

        $remoteId = null;
        if ($ensureOnServer && KdvLicenseClient::isConfigured()) {
            $found = KdvLicenseClient::findLicenses(null, $licenseKey);
            if ($found['ok'] && !empty($found['licenses'][0])) {
                $remoteId = (int) ($found['licenses'][0]['id'] ?? 0);
            } else {
                $plan = match ((string) ($customer['tariff'] ?? 'basic')) {
                    'enterprise' => 'enterprise',
                    'business' => 'business',
                    default => 'starter',
                };
                $created = KdvLicenseClient::createLicense(
                    (string) $customer['domain'],
                    $plan,
                    null,
                    'KDV #' . $customerId . ' assigned',
                    $licenseKey
                );
                if (!$created['ok']) {
                    return ['ok' => false, 'error' => $created['error'] ?? 'Key konnte am Lizenzserver nicht hinterlegt werden.'];
                }
                $remoteId = $created['id'] ?? null;
            }
        }

        self::persistLicense($customerId, $licenseKey, $remoteId);
        return ['ok' => true];
    }

    /**
     * Sperrt SaaS-Kunde + Lizenz (optional).
     *
     * @return array{ok: bool, error?: string}
     */
    public static function suspend(int $customerId, string $blockReason, ?string $blockNote = null, bool $suspendLicense = true): array
    {
        if (!KdvBlockReasons::isValid($blockReason)) {
            return ['ok' => false, 'error' => 'Ungültiger Sperrgrund.'];
        }
        $customer = self::findCustomer($customerId);
        if ($customer === null) {
            return ['ok' => false, 'error' => 'SaaS-Kunde nicht gefunden.'];
        }

        if ($suspendLicense) {
            $key = trim((string) ($customer['license_key'] ?? ''));
            $remoteId = (int) ($customer['license_remote_id'] ?? 0);
            if ($key !== '' && KdvLicenseClient::isConfigured()) {
                $res = $remoteId > 0
                    ? KdvLicenseClient::setStatusById($remoteId, 'suspended')
                    : KdvLicenseClient::setStatusByKey($key, 'suspended');
                if (!$res['ok']) {
                    return ['ok' => false, 'error' => 'Lizenzsperre fehlgeschlagen: ' . ($res['error'] ?? '')];
                }
            }
        }

        KdvCustomerRepository::setBlocked($customerId, $blockReason, $blockNote);
        return ['ok' => true];
    }

    /**
     * Entsperrt SaaS-Kunde + Lizenz.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function unsuspend(int $customerId, bool $activateLicense = true): array
    {
        $customer = self::findCustomer($customerId);
        if ($customer === null) {
            return ['ok' => false, 'error' => 'SaaS-Kunde nicht gefunden.'];
        }

        if ($activateLicense) {
            $key = trim((string) ($customer['license_key'] ?? ''));
            $remoteId = (int) ($customer['license_remote_id'] ?? 0);
            if ($key !== '' && KdvLicenseClient::isConfigured()) {
                $res = $remoteId > 0
                    ? KdvLicenseClient::setStatusById($remoteId, 'active')
                    : KdvLicenseClient::setStatusByKey($key, 'active');
                if (!$res['ok']) {
                    return ['ok' => false, 'error' => 'Lizenz-Entsperrung fehlgeschlagen: ' . ($res['error'] ?? '')];
                }
            }
        }

        KdvCustomerRepository::clearBlocked($customerId);
        return ['ok' => true];
    }

    /**
     * Prüft die Lizenz am Lizenzserver und repariert Akte↔Server-Abweichungen
     * (remote_id, Server-Status passend zur lokalen Sperre). Keine Rechnungs-Auto-Sperre.
     *
     * @return array{
     *   ok: bool,
     *   message?: string,
     *   error?: string,
     *   local_status?: string,
     *   local_blocked?: bool,
     *   block_reason?: string|null,
     *   remote_status?: string|null,
     *   check_valid?: bool|null,
     *   repaired?: list<string>
     * }
     */
    public static function checkOrRepair(int $customerId): array
    {
        $customer = self::findCustomer($customerId);
        if ($customer === null) {
            return ['ok' => false, 'error' => 'SaaS-Kunde nicht gefunden.'];
        }

        $key = strtoupper(trim((string) ($customer['license_key'] ?? '')));
        if ($key === '') {
            return ['ok' => false, 'error' => 'Kein Lizenzschlüssel in der Akte — zuerst zuweisen oder erzeugen.'];
        }
        if (!KdvLicenseClient::isConfigured()) {
            return ['ok' => false, 'error' => 'Lizenzserver-Admin-Token fehlt (KDV-Übersicht).'];
        }

        $domain = strtolower(trim((string) ($customer['domain'] ?? '')));
        $localStatus = (string) ($customer['status'] ?? '');
        $localBlocked = $localStatus === 'gesperrt';
        $blockReason = $localBlocked ? trim((string) ($customer['block_reason'] ?? '')) : '';
        $repaired = [];

        $found = KdvLicenseClient::findLicenses(null, $key);
        if (!$found['ok']) {
            return ['ok' => false, 'error' => $found['error'] ?? 'Lizenzabfrage fehlgeschlagen.'];
        }
        $licenses = $found['licenses'] ?? [];
        if ($licenses === [] && $domain !== '') {
            $byDomain = KdvLicenseClient::findLicenses($domain, null);
            if ($byDomain['ok'] && !empty($byDomain['licenses'])) {
                foreach ($byDomain['licenses'] as $cand) {
                    if (strtoupper(trim((string) ($cand['license_key'] ?? ''))) === $key) {
                        $licenses = [$cand];
                        break;
                    }
                }
            }
        }
        if ($licenses === []) {
            return [
                'ok' => false,
                'error' => 'Lizenz am Server nicht gefunden.',
                'local_status' => $localStatus,
                'local_blocked' => $localBlocked,
                'block_reason' => $blockReason !== '' ? $blockReason : null,
                'remote_status' => null,
                'check_valid' => null,
                'repaired' => [],
            ];
        }

        $remote = $licenses[0];
        $remoteId = (int) ($remote['id'] ?? 0);
        $remoteStatus = strtolower(trim((string) ($remote['status'] ?? '')));
        $storedRemoteId = (int) ($customer['license_remote_id'] ?? 0);

        if ($remoteId > 0 && $remoteId !== $storedRemoteId) {
            self::persistLicense($customerId, $key, $remoteId);
            $repaired[] = 'remote_id';
        }

        $desiredRemote = $localBlocked ? 'suspended' : 'active';
        if ($remoteStatus !== '' && $remoteStatus !== $desiredRemote
            && in_array($desiredRemote, ['active', 'suspended'], true)
            && in_array($remoteStatus, ['active', 'suspended'], true)
        ) {
            $statusRes = $remoteId > 0
                ? KdvLicenseClient::setStatusById($remoteId, $desiredRemote)
                : KdvLicenseClient::setStatusByKey($key, $desiredRemote);
            if (!$statusRes['ok']) {
                return [
                    'ok' => false,
                    'error' => 'Status-Reparatur fehlgeschlagen: ' . ($statusRes['error'] ?? ''),
                    'local_status' => $localStatus,
                    'local_blocked' => $localBlocked,
                    'block_reason' => $blockReason !== '' ? $blockReason : null,
                    'remote_status' => $remoteStatus,
                    'repaired' => $repaired,
                ];
            }
            $remoteStatus = $desiredRemote;
            $repaired[] = 'status';
        }

        $checkValid = null;
        if ($domain !== '') {
            $check = KdvLicenseClient::checkPublic($domain, $key);
            if ($check['ok']) {
                $checkValid = (bool) ($check['valid'] ?? false);
            }
        }

        $parts = [];
        $parts[] = $localBlocked
            ? ('Akte gesperrt' . ($blockReason !== '' ? ' (' . KdvBlockReasons::label($blockReason) . ')' : ''))
            : 'Akte aktiv';
        $parts[] = 'Server: ' . ($remoteStatus !== '' ? $remoteStatus : 'unbekannt');
        if ($checkValid === true) {
            $parts[] = 'Check gültig';
        } elseif ($checkValid === false) {
            $parts[] = 'Check ungültig';
        }
        if ($repaired !== []) {
            $parts[] = 'repariert: ' . implode(', ', $repaired);
        } else {
            $parts[] = 'keine Reparatur nötig';
        }

        return [
            'ok' => true,
            'message' => implode(' · ', $parts),
            'local_status' => $localStatus,
            'local_blocked' => $localBlocked,
            'block_reason' => $blockReason !== '' ? $blockReason : null,
            'remote_status' => $remoteStatus !== '' ? $remoteStatus : null,
            'check_valid' => $checkValid,
            'repaired' => $repaired,
        ];
    }
}
