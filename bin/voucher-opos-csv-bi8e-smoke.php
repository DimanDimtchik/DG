<?php
declare(strict_types=1);

/**
 * BI8e — Dev-Smoke OPOS-CSV:
 *   Preview (Fixtures oder lokale Export-Datei) → optional Live-Entwürfe auf Instanz-DB.
 *   Keine Produktiv-CSV in Git. Kein Auto-Buchen, kein Auto-Kontakt.
 *
 * Usage:
 *   php bin/voucher-opos-csv-bi8e-smoke.php
 *   php bin/voucher-opos-csv-bi8e-smoke.php --file=C:\Exports\offen.csv
 *   php bin/voucher-opos-csv-bi8e-smoke.php --live
 *   php bin/voucher-opos-csv-bi8e-smoke.php --live --file=/path/export.csv
 *   php bin/voucher-opos-csv-bi8e-smoke.php --live --treat-all-as-open
 *   php bin/voucher-opos-csv-bi8e-smoke.php --cleanup
 *
 * Offline (ohne DB): Preview gegen BI8d-Fixtures oder --file.
 * Live (Dev-DB, z. B. ganz-om.de): Entwürfe anlegen, Review prüfen, danach Cleanup.
 */

require dirname(__DIR__) . '/bootstrap.php';

$argvList = $argv ?? [];
$cleanupOnly = in_array('--cleanup', $argvList, true);
$live = in_array('--live', $argvList, true);
$treatAll = in_array('--treat-all-as-open', $argvList, true);
$fileArg = null;
foreach ($argvList as $arg) {
    if (str_starts_with((string) $arg, '--file=')) {
        $fileArg = substr((string) $arg, 7);
        break;
    }
}

$marker = 'BI8e-Smoke';
$fixtureDir = DG_ROOT . '/docs/testdata/import-fixtures/belege';

function bi8e_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @return list<string>
 */
function bi8e_default_fixtures(string $dir): array
{
    return [
        $dir . '/opos-lexoffice-offen.csv',
        $dir . '/opos-sevdesk-offen.csv',
        $dir . '/opos-ohne-status.csv',
    ];
}

/**
 * @return array{vouchers: int}
 */
function bi8e_cleanup(PDO $pdo, string $marker): array
{
    $stmt = $pdo->prepare(
        'SELECT id FROM dg_vouchers WHERE is_draft = 1 AND notes LIKE :m ORDER BY id'
    );
    $stmt->execute(['m' => '%' . $marker . '%']);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach ($ids as $id) {
        if (class_exists('VoucherFileStorage')) {
            VoucherFileStorage::deleteAllForVoucher($id);
        }
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $id]);
    }

    return ['vouchers' => count($ids)];
}

function bi8e_ids_in_review(array $list, int $id): bool
{
    foreach ($list['items'] ?? [] as $row) {
        if ((int) ($row['id'] ?? 0) === $id) {
            return true;
        }
    }

    return false;
}

bi8e_ok(class_exists('VoucherOposCsvImportService'), 'VoucherOposCsvImportService geladen');
bi8e_ok(class_exists('VoucherOposCsvParser'), 'VoucherOposCsvParser geladen');

if ($cleanupOnly) {
    bi8e_ok(Database::isConfigured(), 'Datenbank konfiguriert (Cleanup)');
    $n = bi8e_cleanup(Database::pdo(), $marker);
    echo "CLEANUP: {$n['vouchers']} Smoke-Entwürfe entfernt.\n";
    exit(0);
}

/** @var list<array{path: string, label: string, expect_ok_without_treat: bool|null, min_creatable_with_treat: int|null}> $targets */
$targets = [];
if ($fileArg !== null && $fileArg !== '') {
    $path = $fileArg;
    // Windows/Quotes
    $path = trim($path, " \t\"'");
    bi8e_ok(is_file($path) && is_readable($path), 'Lokale Datei lesbar: ' . $path);
    bi8e_ok(
        VoucherOposCsvImportService::isAllowedFilename($path)
            || VoucherOposCsvImportService::isAllowedFilename(basename($path)),
        'Dateityp CSV/XLSX'
    );
    echo "FILE: lokale Export-Datei (nicht aus Git): {$path}\n";
    $targets[] = [
        'path' => $path,
        'label' => 'lokal:' . basename($path),
        'expect_ok_without_treat' => null,
        'min_creatable_with_treat' => null,
    ];
} else {
    foreach (bi8e_default_fixtures($fixtureDir) as $fx) {
        bi8e_ok(is_file($fx), 'Fixture vorhanden: ' . basename($fx));
    }
    $targets[] = [
        'path' => $fixtureDir . '/opos-lexoffice-offen.csv',
        'label' => 'fixture:opos-lexoffice-offen.csv',
        'expect_ok_without_treat' => true,
        'min_creatable_with_treat' => 4,
    ];
    $targets[] = [
        'path' => $fixtureDir . '/opos-sevdesk-offen.csv',
        'label' => 'fixture:opos-sevdesk-offen.csv',
        'expect_ok_without_treat' => true,
        'min_creatable_with_treat' => 2,
    ];
    $targets[] = [
        'path' => $fixtureDir . '/opos-ohne-status.csv',
        'label' => 'fixture:opos-ohne-status.csv',
        'expect_ok_without_treat' => false,
        'min_creatable_with_treat' => 2,
    ];
}

$optionsBase = ['treat_all_as_open' => $treatAll];
$createdIds = [];

foreach ($targets as $target) {
    $path = $target['path'];
    $label = $target['label'];
    echo "--- {$label} ---\n";

    $previewPlain = VoucherOposCsvImportService::buildPreview($path, ['treat_all_as_open' => false]);
    if ($target['expect_ok_without_treat'] === true) {
        bi8e_ok($previewPlain['ok'] === true, "{$label}: Preview ohne treat ok");
    } elseif ($target['expect_ok_without_treat'] === false) {
        bi8e_ok($previewPlain['ok'] === false, "{$label}: Preview ohne Status abgelehnt");
        bi8e_ok(!empty($previewPlain['needs_treat_all_as_open']), "{$label}: needs_treat_all_as_open");
    } else {
        // Lokale Datei: Status melden, nicht hart scheitern
        if ($previewPlain['ok']) {
            echo "INFO: {$label}: Preview ok, creatable="
                . (int) ($previewPlain['stats']['creatable'] ?? 0) . "\n";
        } else {
            echo "INFO: {$label}: Preview Fehler: "
                . (string) ($previewPlain['error'] ?? '?') . "\n";
            bi8e_ok(
                !empty($previewPlain['needs_treat_all_as_open']) || is_string($previewPlain['error']),
                "{$label}: Fehler nachvollziehbar"
            );
        }
    }

    $useTreat = $treatAll
        || ($target['expect_ok_without_treat'] === false)
        || (!$previewPlain['ok'] && !empty($previewPlain['needs_treat_all_as_open']));
    $preview = VoucherOposCsvImportService::buildPreview($path, [
        'treat_all_as_open' => $useTreat,
    ]);
    if ($target['expect_ok_without_treat'] === false || $useTreat) {
        bi8e_ok($preview['ok'] === true, "{$label}: Preview mit treat/Status ok");
    }
    if ($preview['ok'] && $target['min_creatable_with_treat'] !== null) {
        bi8e_ok(
            (int) ($preview['stats']['creatable'] ?? 0) >= $target['min_creatable_with_treat'],
            "{$label}: creatable >= {$target['min_creatable_with_treat']} (ist "
            . (int) ($preview['stats']['creatable'] ?? 0) . ')'
        );
    }

    // Kein contact_id in Payload-Stichprobe
    if ($preview['ok']) {
        foreach ($preview['rows'] as $row) {
            if (empty($row['can_create'])) {
                continue;
            }
            $payload = VoucherOposCsvImportService::draftPayloadForRow($row, basename($path));
            bi8e_ok(!array_key_exists('contact_id', $payload), "{$label}: Payload ohne contact_id");
            bi8e_ok(
                str_contains((string) ($payload['notes'] ?? ''), 'CSV Lexoffice/sevDesk'),
                "{$label}: Notes Quelle"
            );
            bi8e_ok(!str_contains((string) ($payload['notes'] ?? ''), 'BI8'), "{$label}: keine Plan-Codes");
            break;
        }
    }

    if (!$live) {
        continue;
    }

    bi8e_ok(Database::isConfigured(), 'Datenbank konfiguriert (--live)');
    if (!$preview['ok']) {
        fwrite(STDERR, "FAIL: {$label}: Live-Write braucht gültige Preview\n");
        exit(1);
    }

    $creatable = (int) ($preview['stats']['creatable'] ?? 0);
    if ($creatable < 1) {
        echo "INFO: {$label}: keine übernehmbaren Zeilen — Live-Write übersprungen\n";
        continue;
    }

    // Eindeutige Belegnummern: Temp-Kopie mit Suffix, damit Duplikate nicht stören
    $suffix = strtoupper(bin2hex(random_bytes(2)));
    $tmpDir = sys_get_temp_dir() . '/dg-bi8e-' . bin2hex(random_bytes(3));
    bi8e_ok(@mkdir($tmpDir, 0755, true) || is_dir($tmpDir), 'Temp-Verzeichnis');
    $tmpCsv = $tmpDir . '/' . basename($path);
    $raw = file_get_contents($path);
    bi8e_ok(is_string($raw) && $raw !== '', 'Quelldatei lesbar für Temp');
    // Nur bekannte DEMO-Nummern umsuffixen; lokale Exporte unverändert lassen
    if (str_contains($label, 'fixture:')) {
        $raw = preg_replace_callback(
            '/\b((?:AR|ER|AP|INV|X)-DEMO-[0-9]+)\b/',
            static fn (array $m): string => $m[1] . '-' . $suffix,
            $raw
        ) ?? $raw;
    }
    file_put_contents($tmpCsv, $raw);

    $result = VoucherOposCsvImportService::createDraftsFromFile($tmpCsv, null, [
        'treat_all_as_open' => $useTreat,
    ]);
    bi8e_ok($result['imported'] >= 1, "{$label}: imported >= 1 (ist {$result['imported']})");
    bi8e_ok($result['imported'] === count($result['voucher_ids']), "{$label}: voucher_ids = imported");

    $pdo = Database::pdo();
    foreach ($result['voucher_ids'] as $vid) {
        $vid = (int) $vid;
        $row = VoucherRepository::findById($vid);
        bi8e_ok(is_array($row) && !empty($row['is_draft']), "Voucher {$vid} ist Entwurf");
        bi8e_ok((int) ($row['contact_id'] ?? 0) === 0, "Voucher {$vid} ohne contact_id (kein Auto-Kontakt)");
        // Marker für Cleanup
        $pdo->prepare('UPDATE dg_vouchers SET notes = CONCAT(IFNULL(notes, \'\'), :m) WHERE id = :id')
            ->execute(['m' => "\n{$marker}", 'id' => $vid]);
        $createdIds[] = $vid;
    }

    $review = VoucherImportReviewService::listImportDrafts([
        'gap' => VoucherImportReviewService::GAP_ANY,
        'status' => VoucherImportReviewService::STATUS_OPEN,
    ]);
    foreach ($result['voucher_ids'] as $vid) {
        $vid = (int) $vid;
        bi8e_ok(bi8e_ids_in_review($review, $vid), "Voucher {$vid} in Import-Review");
        $item = null;
        foreach ($review['items'] as $r) {
            if ((int) ($r['id'] ?? 0) === $vid) {
                $item = $r;
                break;
            }
        }
        if (is_array($item)) {
            bi8e_ok(
                ($item['import_source'] ?? '') === VoucherOposCsvImportService::SOURCE
                || ($item['source_label'] ?? '') === 'CSV-Import',
                "Voucher {$vid} Quelle CSV-Import"
            );
            // CSV ersetzt kein PDF → Datei-Lücke erwartet
            bi8e_ok(!empty($item['gaps']['file']), "Voucher {$vid} Datei-Lücke (kein PDF-Original)");
        }
    }

    @unlink($tmpCsv);
    @rmdir($tmpDir);
}

if (!$live) {
    echo "HINT: Offline-Preview OK. Live-Entwürfe auf Dev: php bin/voucher-opos-csv-bi8e-smoke.php --live\n";
    echo "HINT: Lokale Export-Datei: --file=PFAD (nie Produktiv-CSV committen)\n";
    echo "HINT: UI-Mensch: Belege → Offene Posten aus CSV → Fixture/Export → Vorschau → Entwürfe\n";
    echo "voucher-opos-csv-bi8e-smoke OK (BI8e preview)\n";
    exit(0);
}

bi8e_ok($createdIds !== [], 'mindestens ein Live-Entwurf angelegt');
echo 'IDS: ' . implode(',', $createdIds) . "\n";

$n = bi8e_cleanup(Database::pdo(), $marker);
echo "CLEANUP-AFTER: {$n['vouchers']} Smoke-Entwürfe entfernt.\n";
echo "voucher-opos-csv-bi8e-smoke OK (BI8e live)\n";
exit(0);
