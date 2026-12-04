<?php
declare(strict_types=1);

/**
 * BI9e — Dev-Smoke DATEV EXTF Buchungsstapel:
 *   Preview (Fixtures oder lokale Datei) → optional Live-Übernahme in manuelle Buchungen.
 *   Keine Produktiv-EXTF in Git. Kein Auto-Journal ohne Bestätigung.
 *
 * Usage:
 *   php bin/datev-extf-booking-bi9e-smoke.php
 *   php bin/datev-extf-booking-bi9e-smoke.php --file=C:\Exports\buchungsstapel.csv
 *   php bin/datev-extf-booking-bi9e-smoke.php --live
 *   php bin/datev-extf-booking-bi9e-smoke.php --live --file=/path/export.csv
 *   php bin/datev-extf-booking-bi9e-smoke.php --cleanup
 *
 * Offline: Preview gegen BI9e-Fixtures oder --file.
 * Live (Dev-DB): commitPending/commitFromFile → Manuelle Buchungen → Cleanup (Storno).
 */

require dirname(__DIR__) . '/bootstrap.php';

$argvList = $argv ?? [];
$cleanupOnly = in_array('--cleanup', $argvList, true);
$live = in_array('--live', $argvList, true);
$fileArg = null;
foreach ($argvList as $arg) {
    if (str_starts_with((string) $arg, '--file=')) {
        $fileArg = substr((string) $arg, 7);
        break;
    }
}

$marker = 'BI9e-SMOKE';
$fixtureDir = DG_ROOT . '/docs/testdata/import-fixtures/belege';

function bi9e_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @return array{batches: int}
 */
function bi9e_cleanup(PDO $pdo, string $marker): array
{
    $stmt = $pdo->prepare(
        'SELECT id FROM dg_manual_journal_batches
         WHERE description LIKE :m
           AND (voided_at IS NULL OR voided_at = \'0000-00-00 00:00:00\')
         ORDER BY id'
    );
    $stmt->execute(['m' => '%' . $marker . '%']);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $voided = 0;
    foreach ($ids as $id) {
        if ($id < 1) {
            continue;
        }
        try {
            ManualLedgerService::voidBatch($id, null, 'BI9e Smoke-Cleanup');
            $voided++;
        } catch (Throwable $e) {
            echo "WARN: Storno Batch {$id}: " . $e->getMessage() . "\n";
        }
    }

    return ['batches' => $voided];
}

/**
 * Preview-Optionen: Fixture-Konten per Callback, Live ohne Override (Instanz-SKR).
 *
 * @return array<string, mixed>
 */
function bi9e_preview_options(bool $forLive, string $label): array
{
    $opts = [];
    if (!$forLive) {
        $opts['account_exists'] = static function (string $a): bool {
            return in_array($a, ['1200', '8400', '3400'], true);
        };
        if (str_contains($label, 'mismatch')) {
            $opts['consultant_number'] = '12345';
            $opts['client_number'] = '67890';
        } else {
            $opts['consultant_number'] = '12345';
            $opts['client_number'] = '67890';
        }
    }

    return $opts;
}

bi9e_ok(class_exists('DatevExtfBookingImportService'), 'DatevExtfBookingImportService geladen');
bi9e_ok(class_exists('DatevExtfBookingParser'), 'DatevExtfBookingParser geladen');

if ($cleanupOnly) {
    bi9e_ok(Database::isConfigured(), 'Datenbank konfiguriert (Cleanup)');
    $n = bi9e_cleanup(Database::pdo(), $marker);
    echo "CLEANUP: {$n['batches']} Smoke-Stapel storniert.\n";
    exit(0);
}

/** @var list<array{path: string, label: string, expect_ok: bool|null, min_commitable: int|null, expect_mismatch: bool}> $targets */
$targets = [];
if ($fileArg !== null && $fileArg !== '') {
    $path = trim($fileArg, " \t\"'");
    bi9e_ok(is_file($path) && is_readable($path), 'Lokale Datei lesbar: ' . $path);
    bi9e_ok(
        DatevExtfBookingImportService::isAllowedFilename($path)
            || DatevExtfBookingImportService::isAllowedFilename(basename($path)),
        'Dateityp CSV/TXT'
    );
    echo "FILE: lokale EXTF-Datei (nicht aus Git): {$path}\n";
    $targets[] = [
        'path' => $path,
        'label' => 'lokal:' . basename($path),
        'expect_ok' => null,
        'min_commitable' => null,
        'expect_mismatch' => false,
    ];
} else {
    $demo = $fixtureDir . '/datev-extf-buchungsstapel-demo.csv';
    $mis = $fixtureDir . '/datev-extf-buchungsstapel-mismatch.csv';
    bi9e_ok(is_file($demo), 'Fixture demo vorhanden');
    bi9e_ok(is_file($mis), 'Fixture mismatch vorhanden');
    $targets[] = [
        'path' => $demo,
        'label' => 'fixture:datev-extf-buchungsstapel-demo.csv',
        'expect_ok' => true,
        'min_commitable' => 6,
        'expect_mismatch' => false,
    ];
    $targets[] = [
        'path' => $mis,
        'label' => 'fixture:datev-extf-buchungsstapel-mismatch.csv',
        'expect_ok' => true,
        'min_commitable' => 2,
        'expect_mismatch' => true,
    ];
}

$createdBatchIds = [];

foreach ($targets as $target) {
    $path = $target['path'];
    $label = $target['label'];
    echo "--- {$label} ---\n";

    $opts = bi9e_preview_options(false, $label);
    $preview = DatevExtfBookingImportService::buildPreview($path, $opts);

    if ($target['expect_ok'] === true) {
        bi9e_ok($preview['ok'] === true, "{$label}: Preview ok");
    } elseif ($target['expect_ok'] === false) {
        bi9e_ok($preview['ok'] === false, "{$label}: Preview abgelehnt");
    } else {
        if ($preview['ok']) {
            echo 'INFO: ' . $label . ': Preview ok, candidates='
                . (int) ($preview['stats']['candidates'] ?? 0) . "\n";
        } else {
            echo 'INFO: ' . $label . ': Preview Fehler: '
                . (string) ($preview['error'] ?? '?') . "\n";
            bi9e_ok(is_string($preview['error']), "{$label}: Fehler nachvollziehbar");
        }
    }

    if ($preview['ok']) {
        $plan = DatevExtfBookingImportService::buildCommitPlan($preview);
        if ($target['min_commitable'] !== null) {
            bi9e_ok(
                (int) ($plan['stats']['commitable'] ?? 0) >= $target['min_commitable'],
                "{$label}: commitable >= {$target['min_commitable']} (ist "
                . (int) ($plan['stats']['commitable'] ?? 0) . ')'
            );
        }
        if ($target['expect_mismatch']) {
            bi9e_ok(!empty($plan['requires_mismatch_confirm']), "{$label}: Mismatch-Confirm");
        }
        bi9e_ok(($preview['write_enabled'] ?? true) === false, "{$label}: kein Auto-Write in Preview");
        bi9e_ok(!str_contains((string) ($preview['filename'] ?? ''), 'BI9'), "{$label}: Dateiname ohne Plan-Code");
    }

    if (!$live) {
        continue;
    }

    // Live nur Demo-Fixture (ausgeglichen, SKR-Konten 1200/8400/3400) — Mismatch nur Offline prüfen
    if ($target['expect_mismatch']) {
        echo "INFO: {$label}: Live-Übernahme übersprungen (Mismatch-Fixture nur Preview)\n";
        continue;
    }
    if (!$preview['ok']) {
        echo "INFO: {$label}: Live übersprungen (Preview fehlgeschlagen)\n";
        continue;
    }

    bi9e_ok(Database::isConfigured(), 'Datenbank konfiguriert (--live)');

    $tmpDir = sys_get_temp_dir() . '/dg-bi9e-' . bin2hex(random_bytes(3));
    bi9e_ok(@mkdir($tmpDir, 0755, true) || is_dir($tmpDir), 'Temp-Verzeichnis');
    $tmpName = $marker . '-' . basename($path);
    $tmpCsv = $tmpDir . '/' . $tmpName;
    $raw = file_get_contents($path);
    bi9e_ok(is_string($raw) && $raw !== '', 'Quelldatei für Temp lesbar');
    file_put_contents($tmpCsv, $raw);

    // Live: Instanz-SKR + ggf. Confirm für Berater/Mandant und Doppel-Hash
    $livePreview = DatevExtfBookingImportService::buildPreview($tmpCsv);
    bi9e_ok($livePreview['ok'] === true, "{$label}: Live-Preview mit Instanz-SKR");
    $livePlan = DatevExtfBookingImportService::buildCommitPlan($livePreview);
    if (empty($livePlan['ok'])) {
        $reason = is_array($livePlan['block_reasons'] ?? null) && $livePlan['block_reasons'] !== []
            ? (string) $livePlan['block_reasons'][0]
            : 'Commit-Plan blockiert (Konten/Ausgleich prüfen)';
        echo "INFO: {$label}: Live-Write übersprungen — {$reason}\n";
        @unlink($tmpCsv);
        @rmdir($tmpDir);
        continue;
    }

    $result = DatevExtfBookingImportService::commitFromFile($tmpCsv, null, [
        'filename' => $tmpName,
        'confirm_mismatch' => true,
        'confirm_duplicate' => true,
    ]);
    bi9e_ok(!empty($result['ok']), "{$label}: Commit ok — " . (string) ($result['message'] ?? ''));
    bi9e_ok($result['imported'] >= 2, "{$label}: imported >= 2 (ist {$result['imported']})");
    bi9e_ok($result['imported'] > 0 && $result['batch_ids'] !== [], "{$label}: Batch-IDs");

    foreach ($result['batch_ids'] as $bid) {
        $bid = (int) $bid;
        $createdBatchIds[] = $bid;
        $stmt = Database::pdo()->prepare(
            'SELECT id, description, source FROM dg_ledger_postings WHERE manual_batch_id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $bid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        bi9e_ok(is_array($row), "Batch {$bid}: Posting vorhanden");
        bi9e_ok(
            (string) ($row['source'] ?? '') === DatevExtfBookingImportService::LEDGER_SOURCE,
            "Batch {$bid}: source datev_extf"
        );
        $bstmt = Database::pdo()->prepare('SELECT description FROM dg_manual_journal_batches WHERE id = :id');
        $bstmt->execute(['id' => $bid]);
        $desc = (string) $bstmt->fetchColumn();
        bi9e_ok(str_contains($desc, $marker), "Batch {$bid}: Smoke-Marker in Beschreibung");
    }

    @unlink($tmpCsv);
    @rmdir($tmpDir);
}

if (!$live) {
    echo "HINT: Offline-Preview OK. Live auf Dev: php bin/datev-extf-booking-bi9e-smoke.php --live\n";
    echo "HINT: Lokale EXTF-Datei: --file=PFAD (nie Produktiv-EXTF committen)\n";
    echo "HINT: UI-Mensch: Steuerberater-Export → DATEV-Buchungsstapel prüfen → Vorschau → Übernehmen\n";
    echo "datev-extf-booking-bi9e-smoke OK (BI9e preview)\n";
    exit(0);
}

if ($createdBatchIds === []) {
    echo "HINT: Kein Live-Batch angelegt (SKR/Ausgleich?). Offline-Teil war ok.\n";
    echo "datev-extf-booking-bi9e-smoke OK (BI9e live, ohne Write)\n";
    exit(0);
}

echo 'IDS: ' . implode(',', $createdBatchIds) . "\n";
$n = bi9e_cleanup(Database::pdo(), $marker);
echo "CLEANUP-AFTER: {$n['batches']} Smoke-Stapel storniert.\n";
echo "datev-extf-booking-bi9e-smoke OK (BI9e live)\n";
exit(0);
