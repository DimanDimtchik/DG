<?php
declare(strict_types=1);

/**
 * M1d — Push-Konfiguration je Instanz (kein Tenant-Hardcode, kein Key in Git).
 * FCM-Server-Key optional unter Settings-Key `mobile_push` oder Env `DG_MOBILE_FCM_SERVER_KEY`.
 */
final class MobilePushSettings
{
    public const SETTINGS_KEY = 'mobile_push';

    /**
     * @return array{fcm_server_key: string, enabled: bool}
     */
    public static function config(): array
    {
        $defaults = [
            'fcm_server_key' => '',
            'enabled' => true,
        ];
        $envKey = trim((string) (getenv('DG_MOBILE_FCM_SERVER_KEY') ?: ''));
        if (!Database::isConfigured()) {
            return [
                'fcm_server_key' => $envKey,
                'enabled' => true,
            ];
        }
        try {
            $row = SettingsStore::get(self::SETTINGS_KEY, $defaults);
        } catch (Throwable) {
            $row = $defaults;
        }
        $key = trim((string) ($row['fcm_server_key'] ?? ''));
        if ($key === '' && $envKey !== '') {
            $key = $envKey;
        }

        return [
            'fcm_server_key' => $key,
            'enabled' => !empty($row['enabled']),
        ];
    }

    public static function isRemoteSendReady(): bool
    {
        $cfg = self::config();

        return $cfg['enabled'] && $cfg['fcm_server_key'] !== '';
    }
}
