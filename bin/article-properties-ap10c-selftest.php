<?php
declare(strict_types=1);

/**
 * AP10c Guard: CSV/JSON lesen und Prüfliste füllen.
 *
 * Usage: php bin/article-properties-ap10c-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp10c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$servicePath = DG_ROOT . '/src/Catalog/ArticleStandardImportService.php';
assertAp10c(is_readable($servicePath), 'Leser vorhanden');
$service = (string) file_get_contents($servicePath);
assertAp10c(str_contains($service, 'function importUploadedFile'), 'Upload wird gelesen');
assertAp10c(str_contains($service, 'function importStoredPath'), 'Datei im Instanz-Speicher wird gelesen');
assertAp10c(str_contains($service, "'preview'"), 'Lauf bleibt Vorschau');
assertAp10c(!preg_match('/UPDATE\s+dg_calendar_articles/i', $service), 'Leser schreibt den Stamm nicht');
assertAp10c(!preg_match('/INSERT\s+INTO\s+dg_article_property_values/i', $service), 'Leser legt keinen Merkmalwert an');
assertAp10c(!preg_match('/dg_stock_movements/i', $service), 'Leser bucht keinen Bestand');
assertAp10c(!preg_match('#https?://#', $service) || str_contains($service, 'lokale Datei'), 'Kein Katalogabruf');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp10c(str_contains($autoload, 'ArticleStandardImportService'), 'Autoload kennt den Leser');

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp10c(str_contains($view, 'Klassifikation einlesen'), 'Katalog hat den Block zum Einlesen');
assertAp10c(str_contains($view, 'ETIM und eCl@ss nur aus einer eigenen Datei'), 'Lizenzhinweis steht am Einlesen');
assertAp10c(str_contains($view, 'name="standard_import_file"'), 'Upload-Feld vorhanden');
assertAp10c(str_contains($view, 'articles_standard_import'), 'Einlesen hat einen eigenen Absender');
assertAp10c(str_contains($view, 'dg-table'), 'Prüfliste ist eine Tabelle');
assertAp10c(!preg_match('/\bAP10c?\b/', $view), 'Keine Plan-Codes in der View');
assertAp10c(str_contains($view, 'articles_standard_import'), 'Einlesen bleibt ein eigener Absender');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp10c(str_contains($index, 'articles_standard_import'), 'Katalog nimmt das Einlesen an');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Lauf (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP10c Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$articleId = 0;
$importIds = [];
$groupId = 0;
$storageFile = '';
$allgemeinWasActive = null;
$allgemeinId = 0;

try {
    MigrationRunner::runPending();
    assertAp10c(ArticleStandardImportService::tablesReady(), 'Prüfliste bereit');
    assertAp10c(ArticlePropertyRepository::tablesReady(), 'Merkmale bereit');

    $allgemein = ArticlePropertyRepository::findGroupByCode('allgemein');
    assertAp10c($allgemein !== null, 'Gruppe allgemein vorhanden');
    $allgemeinId = (int) ($allgemein['id'] ?? 0);
    $allgemeinWasActive = !empty($allgemein['instance_active']);
    if (!$allgemeinWasActive) {
        ArticlePropertyRepository::setGroupActive($allgemeinId, true);
    }

    $suffix = strtoupper(bin2hex(random_bytes(2)));
    $number = 'AP10C-' . $suffix;
    $gtin = 'AP10CGTIN' . $suffix;
    $ins = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty, class_system, class_code, class_label)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 1, 4, :class_system, :class_code, :class_label)'
    );
    $ins->execute([
        'article_number' => $number,
        'catalog_kind' => 'product',
        'gtin' => $gtin,
        'title' => 'Selftest Klassifikation einlesen',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 3.5,
        'work_minutes' => 0,
        'class_system' => 'gpc',
        'class_code' => '10001234',
        'class_label' => 'Getränk',
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp10c($articleId > 0, 'Artikel für den Leser angelegt');

    $material = null;
    foreach (ArticlePropertyRepository::listProperties($allgemeinId, false) as $prop) {
        if ((string) ($prop['code'] ?? '') === 'material') {
            $material = $prop;
            break;
        }
    }
    assertAp10c($material !== null, 'Merkmal material vorhanden');
    ArticlePropertyRepository::setValue($articleId, (int) $material['id'], 'Holz');

    $inactiveCode = 'ap10c_inaktiv_' . strtolower($suffix);
    $groupId = ArticlePropertyRepository::saveGroup([
        'code' => $inactiveCode,
        'label' => 'Selftest inaktiv',
        'sort_order' => 900,
    ]);
    ArticlePropertyRepository::saveProperty([
        'group_id' => $groupId,
        'code' => 'hinweis',
        'label' => 'Hinweis',
        'data_type' => 'text',
    ]);

    $before = $pdo->prepare('SELECT class_code, class_label, stock_qty, price_gross, title FROM dg_calendar_articles WHERE id = :id');
    $before->execute(['id' => $articleId]);
    $beforeRow = $before->fetch(PDO::FETCH_ASSOC);
    assertAp10c(is_array($beforeRow), 'Artikel vor dem Einlesen lesbar');
    $valueCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM dg_article_property_values')->fetchColumn();

    if (!is_dir(DG_STORAGE)) {
        mkdir(DG_STORAGE, 0775, true);
    }
    $storageFile = dg_storage_path('ap10c-selftest-' . strtolower($suffix) . '.csv');
    $csv = "article_number,gtin,class_system,class_code,class_label,group_code,property_code,property_value\n"
        . $number . "," . $gtin . ",gpc,10009999,Getränk,allgemein,material,Glas\n"
        . "UNBEKANNT-" . $suffix . ",,gpc,10000001,,,,\n"
        . $number . ",,,,," . $inactiveCode . ",hinweis,Bitte nicht\n"
        . $number . ",,,,,,,\n";
    file_put_contents($storageFile, $csv);

    $result = ArticleStandardImportService::importStoredPath($storageFile);
    $importIds[] = (int) $result['import_id'];
    assertAp10c($result['import_id'] > 0, 'CSV erzeugt einen Lauf');

    $rows = ArticleStandardImportService::rowsForImport((int) $result['import_id']);
    $byField = [];
    foreach ($rows as $row) {
        $byField[(string) ($row['field_key'] ?? '') . '|' . (string) ($row['row_status'] ?? '')] = $row;
    }
    assertAp10c(isset($byField['class_code|conflict']), 'Abweichender Klassifikationscode ist Konflikt');
    assertAp10c((string) ($byField['class_code|conflict']['old_value'] ?? '') === '10001234', 'Konflikt zeigt den alten Code');
    assertAp10c((string) ($byField['class_code|conflict']['new_value'] ?? '') === '10009999', 'Konflikt zeigt den neuen Code');
    assertAp10c(isset($byField['class_label|same']), 'Gleicher Text bleibt gleich');
    assertAp10c(isset($byField['material|conflict']), 'Abweichendes Merkmal ist Konflikt');
    assertAp10c((string) ($byField['material|conflict']['old_value'] ?? '') === 'Holz', 'Merkmal-Konflikt zeigt den alten Wert');

    $unmatched = array_values(array_filter(
        $rows,
        static fn (array $row): bool => (string) ($row['row_status'] ?? '') === 'unmatched'
    ));
    assertAp10c($unmatched !== [], 'Unbekannte Nummer ist ohne Treffer');
    assertAp10c(($unmatched[0]['article_id'] ?? null) === null, 'Ohne Treffer bleibt der Artikel leer');

    $inactiveRejected = array_values(array_filter(
        $rows,
        static fn (array $row): bool => (string) ($row['row_status'] ?? '') === 'rejected'
            && str_contains((string) ($row['reject_reason'] ?? ''), 'inaktiven')
    ));
    assertAp10c($inactiveRejected !== [], 'Inaktive Gruppe wird abgelehnt');

    $after = $pdo->prepare('SELECT class_code, class_label, stock_qty, price_gross, title FROM dg_calendar_articles WHERE id = :id');
    $after->execute(['id' => $articleId]);
    $afterRow = $after->fetch(PDO::FETCH_ASSOC);
    assertAp10c(is_array($afterRow), 'Artikel nach dem Einlesen lesbar');
    foreach (['class_code', 'class_label', 'stock_qty', 'price_gross', 'title'] as $field) {
        assertAp10c((string) ($afterRow[$field] ?? '') === (string) ($beforeRow[$field] ?? ''), "Konflikt lässt {$field} unverändert");
    }
    $materialNow = '';
    foreach (ArticlePropertyRepository::valuesForArticle($articleId, false) as $valueRow) {
        if ((string) ($valueRow['property_code'] ?? '') === 'material') {
            $materialNow = (string) ($valueRow['value'] ?? '');
        }
        assertAp10c((string) ($valueRow['property_code'] ?? '') !== 'hinweis', 'Inaktive Gruppe legt kein Merkmal an');
    }
    assertAp10c($materialNow === 'Holz', 'Konflikt überschreibt das Merkmal nicht');
    $valueCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM dg_article_property_values')->fetchColumn();
    assertAp10c($valueCountAfter === $valueCountBefore, 'Einlesen legt keinen Merkmalwert an');

    $unknownPath = dg_storage_path('ap10c-unknown-' . strtolower($suffix) . '.csv');
    file_put_contents(
        $unknownPath,
        "article_number,class_system,class_code,fremde_spalte\n" . $number . ",gpc,1,x\n"
    );
    $unknown = ArticleStandardImportService::importStoredPath($unknownPath);
    $importIds[] = (int) $unknown['import_id'];
    $unknownRows = ArticleStandardImportService::rowsForImport((int) $unknown['import_id']);
    assertAp10c(($unknownRows[0]['row_status'] ?? '') === 'rejected', 'Unbekannte Spalte lehnt die Zeile ab');
    assertAp10c(str_contains((string) ($unknownRows[0]['reject_reason'] ?? ''), 'fremde_spalte'), 'Ablehnung nennt die Spalte');
    @unlink($unknownPath);

    $jsonPath = dg_storage_path('ap10c-selftest-' . strtolower($suffix) . '.json');
    file_put_contents($jsonPath, json_encode([
        [
            'article_number' => $number,
            'class_system' => 'GPC',
            'class_code' => '10001234',
            'group_code' => 'allgemein',
            'property_code' => 'farbe',
            'property_value' => 'Blau',
        ],
    ], JSON_UNESCAPED_UNICODE));
    $json = ArticleStandardImportService::importStoredPath($jsonPath);
    $importIds[] = (int) $json['import_id'];
    $jsonRows = ArticleStandardImportService::rowsForImport((int) $json['import_id']);
    $jsonSame = false;
    $jsonNew = false;
    foreach ($jsonRows as $jsonRow) {
        if (($jsonRow['field_key'] ?? '') === 'class_code' && ($jsonRow['row_status'] ?? '') === 'same') {
            $jsonSame = true;
        }
        if (($jsonRow['field_key'] ?? '') === 'farbe' && ($jsonRow['row_status'] ?? '') === 'new') {
            $jsonNew = true;
        }
    }
    assertAp10c($jsonSame, 'JSON erkennt den gleichen Klassifikationscode');
    assertAp10c($jsonNew, 'JSON legt ein neues Merkmal nur in die Prüfliste');
    $farbeStored = false;
    foreach (ArticlePropertyRepository::valuesForArticle($articleId, true) as $valueRow) {
        if ((string) ($valueRow['property_code'] ?? '') === 'farbe') {
            $farbeStored = true;
        }
    }
    assertAp10c(!$farbeStored, 'Neues Merkmal wird nicht am Artikel gespeichert');
    @unlink($jsonPath);

    $outside = sys_get_temp_dir() . '/ap10c-outside-' . strtolower($suffix) . '.csv';
    file_put_contents($outside, "article_number,class_system\n" . $number . ",gpc\n");
    $outsideRejected = false;
    try {
        ArticleStandardImportService::importStoredPath($outside);
    } catch (InvalidArgumentException $e) {
        $outsideRejected = str_contains($e->getMessage(), 'außerhalb');
    }
    @unlink($outside);
    assertAp10c($outsideRejected, 'Pfad außerhalb des Speichers wird abgelehnt');

    $semiPath = dg_storage_path('ap10c-semi-' . strtolower($suffix) . '.csv');
    file_put_contents($semiPath, "article_number;class_system;class_code\n" . $number . ";gpc;10001234\n");
    $semi = ArticleStandardImportService::importStoredPath($semiPath);
    $importIds[] = (int) $semi['import_id'];
    $semiRows = ArticleStandardImportService::rowsForImport((int) $semi['import_id']);
    $semiSame = false;
    foreach ($semiRows as $semiRow) {
        if (($semiRow['field_key'] ?? '') === 'class_code' && ($semiRow['row_status'] ?? '') === 'same') {
            $semiSame = true;
        }
    }
    assertAp10c($semiSame, 'CSV mit Semikolon wird gelesen');
    @unlink($semiPath);

    $urlRejected = false;
    try {
        ArticleStandardImportService::importStoredPath('https://example.invalid/katalog.csv');
    } catch (InvalidArgumentException $e) {
        $urlRejected = str_contains($e->getMessage(), 'lokale Datei');
    }
    assertAp10c($urlRejected, 'Netzadresse wird abgelehnt');

    $still = $pdo->prepare('SELECT class_code, stock_qty FROM dg_calendar_articles WHERE id = :id');
    $still->execute(['id' => $articleId]);
    $stillRow = $still->fetch(PDO::FETCH_ASSOC);
    assertAp10c(is_array($stillRow) && (string) ($stillRow['class_code'] ?? '') === '10001234', 'Weitere Läufe ändern die Klassifikation nicht');
    assertAp10c((float) ($stillRow['stock_qty'] ?? -1) === 4.0, 'Weitere Läufe ändern den Bestand nicht');
} finally {
    foreach ($importIds as $importId) {
        if ($importId < 1) {
            continue;
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_standard_import_rows WHERE import_id = :id')->execute(['id' => $importId]);
            $pdo->prepare('DELETE FROM dg_article_standard_imports WHERE id = :id')->execute(['id' => $importId]);
        } catch (Throwable) {
        }
    }
    if ($storageFile !== '' && is_file($storageFile)) {
        @unlink($storageFile);
    }
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
    if ($groupId > 0) {
        ArticlePropertyRepository::deleteGroup($groupId);
    }
    if ($allgemeinId > 0 && $allgemeinWasActive === false) {
        try {
            ArticlePropertyRepository::setGroupActive($allgemeinId, false);
        } catch (Throwable) {
        }
    }
}

echo "AP10c Selftest OK\n";
exit(0);
