<?php
declare(strict_types=1);

/**
 * Ringpuffer kritischer Fehlermeldungen der Kundeninstanz (nur Instanz-Storage).
 *
 * Lesen für KDV-Akte; Schreiben optional über record().
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB6
 */
final class KdvInstanceCriticalErrorService
{
    public const DEFAULT_LIMIT = 10;
    public const MAX_STORED = 50;

    private const REL_FILE = '/kdv-critical-errors.json';

    /** @var list<array{at: string, message: string}>|null */
    private static $memoryForTests = null;

    /**
     * @param list<array{at?: string, message?: string}>|null $entries null = zurück auf Datei/Storage
     */
    public static function useMemoryForTests(?array $entries): void
    {
        if ($entries === null) {
            self::$memoryForTests = null;

            return;
        }
        self::$memoryForTests = self::normalizeList($entries, self::MAX_STORED);
    }

    /**
     * @return list<array{at: string, message: string}>
     */
    public static function recent(int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_STORED, $limit));
        $all = self::loadAll();

        return array_slice($all, 0, $limit);
    }

    /**
     * Fixture-/Test-Hilfsmethode: normalisiert Rohzeilen zu Anzeige-Einträgen.
     *
     * @param list<array{at?: string, message?: string}> $entries
     * @return list<array{at: string, message: string}>
     */
    public static function recentFromEntries(array $entries, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_STORED, $limit));

        return array_slice(self::normalizeList($entries, self::MAX_STORED), 0, $limit);
    }

    public static function record(string $message, ?string $at = null): void
    {
        $message = trim($message);
        if ($message === '') {
            return;
        }
        $message = mb_substr($message, 0, 500);
        $at = $at !== null && trim($at) !== '' ? trim($at) : gmdate('c');

        $all = self::loadAll();
        array_unshift($all, ['at' => $at, 'message' => $message]);
        $all = array_slice($all, 0, self::MAX_STORED);
        self::saveAll($all);
    }

    /**
     * @return list<array{at: string, message: string}>
     */
    private static function loadAll(): array
    {
        if (self::$memoryForTests !== null) {
            return self::$memoryForTests;
        }

        $path = self::storagePath();
        if ($path === null || !is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }
        $list = is_array($data['errors'] ?? null) ? $data['errors'] : $data;

        return self::normalizeList(is_array($list) ? $list : [], self::MAX_STORED);
    }

    /**
     * @param list<array{at: string, message: string}> $all
     */
    private static function saveAll(array $all): void
    {
        if (self::$memoryForTests !== null) {
            self::$memoryForTests = $all;

            return;
        }

        $path = self::storagePath();
        if ($path === null) {
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $json = json_encode(['errors' => $all], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            return;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
        }
    }

    private static function storagePath(): ?string
    {
        if (defined('DG_STORAGE') && is_string(DG_STORAGE) && DG_STORAGE !== '') {
            return rtrim(DG_STORAGE, '/\\') . self::REL_FILE;
        }

        return null;
    }

    /**
     * @param list<mixed> $entries
     * @return list<array{at: string, message: string}>
     */
    private static function normalizeList(array $entries, int $max): array
    {
        $out = [];
        foreach ($entries as $row) {
            if (!is_array($row)) {
                continue;
            }
            $message = trim((string) ($row['message'] ?? ''));
            if ($message === '') {
                continue;
            }
            $at = trim((string) ($row['at'] ?? ''));
            if ($at === '') {
                $at = gmdate('c');
            }
            $out[] = [
                'at' => $at,
                'message' => mb_substr($message, 0, 500),
            ];
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }
}
