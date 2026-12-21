<?php
declare(strict_types=1);

/**
 * AP10d Guard: Übernahme nach Bestätigung.
 *
 * Usage: php bin/article-properties-ap10d-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp10d(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$servicePath = DG_ROOT . '/src/Catalog/ArticleStandardImportService.php';
$service = (string) file_get_contents($servicePath);
assertAp10d(str_contains($service, 'function applyConfirmed'), 'Übernahme ist eine eigene Funktion');
assertAp10d(str_contains($service, 'Bitte die Übernahme bestätigen'), 'Ohne Bestätigung wird abgelehnt');
assertAp10d(str_contains($service, "row_status = 'kept'"), 'Behalten setzt den Zeilenstand');
assertAp10d(str_contains($service, 'applyClassificationField'), 'Klassifikation geht über den Stamm');
assertAp10d(str_contains($service, 'ArticlePropertyRepository::setValue'), 'Merkmal geht über den bestehenden Wert');
assertAp10d(!preg_match('/dg_stock_movements/i', $service), 'Übernahme bucht keinen Bestand');
assertAp10d(!preg_match('/dg_vouchers/i', $service), 'Übernahme ändert keinen Beleg');

$repo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp10d(str_contains($repo, 'function applyClassificationField'), 'Stamm kann ein Klassifikationsfeld setzen');
assertAp10d(str_contains($repo, 'recordRoleChanges'), 'Klassifikation schreibt die Historie');

$props = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyRepository.php');
assertAp10d(str_contains($props, 'function findActiveProperty'), 'Merkmal wird nur aus aktiver Gruppe gelesen');

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp10d(str_contains($view, 'articles_standard_apply'), 'Prüfliste kann übernehmen');
assertAp10d(str_contains($view, 'standard_import_confirm'), 'Bestätigung ist sichtbar');
assertAp10d(str_contains($view, 'value="keep"'), 'Konflikt kann behalten werden');
assertAp10d(str_contains($view, 'value="apply"'), 'Konflikt kann übernommen werden');
assertAp10d(str_contains($view, 'dg-table'), 'Prüfliste bleibt eine Tabelle');
assertAp10d(str_contains($view, 'dg-form-actions'), 'Übernahme steht in der Aktionszeile');
assertAp10d(!preg_match('/\bAP10d?\b/', $view), 'Keine Plan-Codes in der View');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp10d(str_contains($index, 'articles_standard_apply'), 'Katalog nimmt die Übernahme an');
assertAp10d(str_contains($index, 'standard_import_confirm'), 'Katalog prüft die Bestätigung');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Lauf (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP10d Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$articleId = 0;
$importIds = [];
$allgemeinWasActive = null;
$allgemeinId = 0;
$storageFiles = [];

try {
    MigrationRunner::runPending();
    assertAp10d(ArticleStandardImportService::tablesReady(), 'Prüfliste bereit');
    assertAp10d(ArticlePropertyRepository::tablesReady(), 'Merkmale bereit');

    $allgemein = ArticlePropertyRepository::findGroupByCode('allgemein');
    assertAp10d($allgemein !== null, 'Gruppe allgemein vorhanden');
    $allgemeinId = (int) ($allgemein['id'] ?? 0);
    $allgemeinWasActive = !empty($allgemein['instance_active']);
    if (!$allgemeinWasActive) {
        ArticlePropertyRepository::setGroupActive($allgemeinId, true);
    }

    $suffix = strtoupper(bin2hex(random_bytes(2)));
    $number = 'AP10D-' . $suffix;
    $ins = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty, class_system, class_code, class_label)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 1, 4, :class_system, :class_code, :class_label)'
    );
    $ins->execute([
        'article_number' => $number,
        'catalog_kind' => 'product',
        'gtin' => 'AP10DGTIN' . $suffix,
        'title' => 'Selftest Klassifikation übernehmen',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 3.5,
        'work_minutes' => 0,
        'class_system' => 'gpc',
        'class_code' => '10001234',
        'class_label' => 'Getränk',
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp10d($articleId > 0, 'Artikel für die Übernahme angelegt');

    $material = null;
    $farbe = null;
    foreach (ArticlePropertyRepository::listProperties($allgemeinId, false) as $prop) {
        $code = (string) ($prop['code'] ?? '');
        if ($code === 'material') {
            $material = $prop;
        }
        if ($code === 'farbe') {
            $farbe = $prop;
        }
    }
    assertAp10d($material !== null, 'Merkmal material vorhanden');
    assertAp10d($farbe !== null, 'Merkmal farbe vorhanden');
    ArticlePropertyRepository::setValue($articleId, (int) $material['id'], 'Holz');

    $historyBefore = (int) $pdo->query(
        'SELECT COUNT(*) FROM dg_article_property_history WHERE article_id = ' . $articleId
    )->fetchColumn();
    $voucherBefore = null;
    $voucherTable = $pdo->query("SHOW TABLES LIKE 'dg_vouchers'");
    if ($voucherTable !== false && $voucherTable->fetchColumn() !== false) {
        $voucherBefore = (int) $pdo->query('SELECT COUNT(*) FROM dg_vouchers')->fetchColumn();
    }
    $movementBefore = null;
    $movementTable = $pdo->query("SHOW TABLES LIKE 'dg_stock_movements'");
    if ($movementTable !== false && $movementTable->fetchColumn() !== false) {
        $stmtMove = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
        $stmtMove->execute(['id' => $articleId]);
        $movementBefore = (int) $stmtMove->fetchColumn();
    }

    if (!is_dir(DG_STORAGE)) {
        mkdir(DG_STORAGE, 0775, true);
    }
    $storageFile = dg_storage_path('ap10d-selftest-' . strtolower($suffix) . '.csv');
    $storageFiles[] = $storageFile;
    $csv = "article_number,class_system,class_code,class_label,group_code,property_code,property_value\n"
        . $number . ",gpc,10009999,Getränk,allgemein,material,Glas\n"
        . $number . ",,,,allgemein,farbe,Blau\n";
    file_put_contents($storageFile, $csv);
    $result = ArticleStandardImportService::importStoredPath($storageFile);
    $importId = (int) $result['import_id'];
    $importIds[] = $importId;

    $rows = ArticleStandardImportService::rowsForImport($importId);
    $ids = [];
    foreach ($rows as $row) {
        $ids[(string) ($row['field_key'] ?? '') . '|' . (string) ($row['row_status'] ?? '')] = (int) ($row['id'] ?? 0);
    }
    assertAp10d(($ids['class_code|conflict'] ?? 0) > 0, 'Klassifikationscode ist Konflikt');
    assertAp10d(($ids['material|conflict'] ?? 0) > 0, 'Merkmal ist Konflikt');
    assertAp10d(($ids['farbe|new'] ?? 0) > 0, 'Neues Merkmal ist neu');
    assertAp10d(($ids['class_label|same'] ?? 0) > 0, 'Gleiche Bezeichnung bleibt gleich');

    $unconfirmed = false;
    try {
        ArticleStandardImportService::applyConfirmed($importId, [$ids['farbe|new']], [], false);
    } catch (InvalidArgumentException $e) {
        $unconfirmed = str_contains($e->getMessage(), 'bestätigen');
    }
    assertAp10d($unconfirmed, 'Ohne Bestätigung wird nichts übernommen');

    $still = CalendarArticleRepository::findById($articleId);
    assertAp10d(is_array($still) && (string) ($still['class_code'] ?? '') === '10001234', 'Ohne Bestätigung bleibt der Code');

    $kept = ArticleStandardImportService::applyConfirmed(
        $importId,
        [],
        [$ids['material|conflict'] => 'keep'],
        true
    );
    assertAp10d($kept['kept'] === 1, 'Behalten zählt die Konfliktzeile');
    $materialNow = '';
    foreach (ArticlePropertyRepository::valuesForArticle($articleId, false) as $valueRow) {
        if ((string) ($valueRow['property_code'] ?? '') === 'material') {
            $materialNow = (string) ($valueRow['value'] ?? '');
        }
    }
    assertAp10d($materialNow === 'Holz', 'Behalten lässt den alten Wert');

    $openClose = false;
    try {
        ArticleStandardImportService::closeRun($importId);
    } catch (InvalidArgumentException $e) {
        $openClose = str_contains($e->getMessage(), 'Konflikt');
    }
    assertAp10d($openClose, 'Offener Konflikt verhindert den Abschluss');

    $applied = ArticleStandardImportService::applyConfirmed(
        $importId,
        [$ids['farbe|new']],
        [$ids['class_code|conflict'] => 'apply'],
        true
    );
    assertAp10d($applied['applied'] === 2, 'Markierte neue Zeile und Konflikt werden übernommen');

    $after = CalendarArticleRepository::findById($articleId);
    assertAp10d(is_array($after) && (string) ($after['class_code'] ?? '') === '10009999', 'Übernehmen schreibt den neuen Code');
    assertAp10d((float) ($after['stock_qty'] ?? -1) === 4.0, 'Übernahme lässt den Bestand');
    assertAp10d((float) ($after['price_gross'] ?? 0) === 3.5, 'Übernahme lässt den Preis');
    $farbeNow = '';
    foreach (ArticlePropertyRepository::valuesForArticle($articleId, false) as $valueRow) {
        if ((string) ($valueRow['property_code'] ?? '') === 'farbe') {
            $farbeNow = (string) ($valueRow['value'] ?? '');
        }
        if ((string) ($valueRow['property_code'] ?? '') === 'material') {
            assertAp10d((string) ($valueRow['value'] ?? '') === 'Holz', 'Behaltenes Merkmal bleibt');
        }
    }
    assertAp10d($farbeNow === 'Blau', 'Neues Merkmal steht am Artikel');

    $history = ArticlePropertyHistoryRepository::listForArticle($articleId, 50);
    $sawCode = false;
    $sawFarbe = false;
    foreach ($history as $entry) {
        if (($entry['field_key'] ?? '') === 'class_code' && ($entry['new_value'] ?? '') === '10009999') {
            $sawCode = true;
        }
        if (($entry['field_key'] ?? '') === 'farbe') {
            $sawFarbe = true;
        }
    }
    assertAp10d($sawCode, 'Übernehmen schreibt die Klassifikation in die Historie');
    assertAp10d($sawFarbe, 'Übernehmen schreibt das Merkmal in die Historie');
    $historyAfterKeep = false;
    foreach ($history as $entry) {
        if (($entry['field_key'] ?? '') === 'material' && ($entry['new_value'] ?? '') === 'Glas') {
            $historyAfterKeep = true;
        }
    }
    assertAp10d(!$historyAfterKeep, 'Behalten schreibt keine Merkmal-Historie für den Dateiwert');

    $closed = ArticleStandardImportService::closeRun($importId);
    assertAp10d(str_contains($closed, 'abgeschlossen'), 'Lauf ohne offenen Konflikt wird abgeschlossen');
    $statusStmt = $pdo->prepare('SELECT status FROM dg_article_standard_imports WHERE id = :id');
    $statusStmt->execute(['id' => $importId]);
    assertAp10d((string) $statusStmt->fetchColumn() === 'applied', 'Abgeschlossener Lauf ist übernommen');

    $discardFile = dg_storage_path('ap10d-discard-' . strtolower($suffix) . '.csv');
    $storageFiles[] = $discardFile;
    file_put_contents($discardFile, "article_number,class_system,class_code\n" . $number . ",gpc,10001111\n");
    $discardImport = ArticleStandardImportService::importStoredPath($discardFile);
    $importIds[] = (int) $discardImport['import_id'];
    ArticleStandardImportService::discardRun((int) $discardImport['import_id']);
    $afterDiscard = CalendarArticleRepository::findById($articleId);
    assertAp10d(is_array($afterDiscard) && (string) ($afterDiscard['class_code'] ?? '') === '10009999', 'Verwerfen ändert den Artikel nicht');

    if ($voucherBefore !== null) {
        $voucherAfter = (int) $pdo->query('SELECT COUNT(*) FROM dg_vouchers')->fetchColumn();
        assertAp10d($voucherAfter === $voucherBefore, 'Übernahme lässt die Belege');
    }
    if ($movementBefore !== null) {
        $stmtMove = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
        $stmtMove->execute(['id' => $articleId]);
        assertAp10d((int) $stmtMove->fetchColumn() === $movementBefore, 'Übernahme legt keine Bestandsbewegung an');
    }
    $historyCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM dg_article_property_history WHERE article_id = ' . $articleId
    )->fetchColumn();
    assertAp10d($historyCount > $historyBefore, 'Historie ist nach der Übernahme gewachsen');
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
    foreach ($storageFiles as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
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
    if ($allgemeinId > 0 && $allgemeinWasActive === false) {
        try {
            ArticlePropertyRepository::setGroupActive($allgemeinId, false);
        } catch (Throwable) {
        }
    }
}

echo "AP10d Selftest OK\n";
exit(0);
