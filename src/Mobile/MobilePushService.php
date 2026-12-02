<?php
declare(strict_types=1);

/**
 * M1d — Push versenden (FCM Legacy HTTP, nur wenn Instanz-Key gesetzt).
 * Ohne Key: Geräte bleiben registriert, Versand wird übersprungen (kein Fehler für Buchung).
 */
final class MobilePushService
{
    /**
     * @param list<string> $deviceTokens
     * @return array{attempted: int, sent: int, skipped: int, reason?: string}
     */
    public static function sendToTokens(array $deviceTokens, string $title, string $body, array $data = []): array
    {
        $tokens = [];
        foreach ($deviceTokens as $t) {
            $t = trim((string) $t);
            if ($t !== '') {
                $tokens[$t] = true;
            }
        }
        $tokens = array_keys($tokens);
        if ($tokens === []) {
            return ['attempted' => 0, 'sent' => 0, 'skipped' => 0, 'reason' => 'no_tokens'];
        }
        if (!MobilePushSettings::isRemoteSendReady()) {
            return [
                'attempted' => count($tokens),
                'sent' => 0,
                'skipped' => count($tokens),
                'reason' => 'fcm_not_configured',
            ];
        }
        $cfg = MobilePushSettings::config();
        $sent = 0;
        $skipped = 0;
        foreach ($tokens as $token) {
            if (self::postFcmLegacy($cfg['fcm_server_key'], $token, $title, $body, $data)) {
                $sent++;
            } else {
                $skipped++;
            }
        }

        return [
            'attempted' => count($tokens),
            'sent' => $sent,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param array<string, scalar|null> $data
     */
    private static function postFcmLegacy(string $serverKey, string $token, string $title, string $body, array $data): bool
    {
        $payload = [
            'to' => $token,
            'priority' => 'high',
            'notification' => [
                'title' => mb_substr($title, 0, 120),
                'body' => mb_substr($body, 0, 240),
                'sound' => 'default',
            ],
            'data' => array_map(static fn ($v) => $v === null ? '' : (string) $v, $data),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            return false;
        }
        if (function_exists('curl_init')) {
            $ch = curl_init('https://fcm.googleapis.com/fcm/send');
            if ($ch === false) {
                return false;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: key=' . $serverKey,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
            ]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($raw) || $code < 200 || $code >= 300) {
                error_log('DG MobilePush FCM HTTP ' . $code);

                return false;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return false;
            }

            return (int) ($decoded['success'] ?? 0) > 0;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: key={$serverKey}\r\nContent-Type: application/json\r\n",
                'content' => $json,
                'timeout' => 8,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents('https://fcm.googleapis.com/fcm/send', false, $ctx);
        if (!is_string($raw)) {
            return false;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) && (int) ($decoded['success'] ?? 0) > 0;
    }
}
