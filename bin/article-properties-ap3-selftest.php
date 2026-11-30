<?php
declare(strict_types=1);

/**
 * AP3 Guard: Basis-Seeds Gruppen + Kern-Merkmale.
 *
 * Usage: php bin/article-properties-ap3-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp3(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migration = DG_ROOT . '/database/migrations/163_article_property_base_seeds.sql';
assertAp3(is_readable($migration), 'Migration 163_article_property_base_seeds.sql vorhanden');
$migBody = (string) file_get_contents($migration);

$requiredGroupCodes = ['allgemein', 'masse_gewicht', 'lagerung', 'dienstleistung'];
foreach ($requiredGroupCodes as $code) {
    assertAp3(str_contains($migBody, "'" . $code . "'"), "Seed enthält Gruppe {$code}");
}

$requiredPropertyCodes = [
    'material',
    'farbe',
    'hersteller',
    'gewicht_netto_kg',
    'laenge_mm',
    'breite_mm',
    'hoehe_mm',
    'lagerhinweis',
    'temp_min_c',
    'temp_max_c',
    'gefahrstoff',
    'dauer_minuten',
    'vor_ort',
];
foreach ($requiredPropertyCodes as $code) {
    assertAp3(str_contains($migBody, "'" . $code . "'"), "Seed enthält Merkmal {$code}");
}

assertAp3(
    str_contains($migBody, 'track_stock') && str_contains($migBody, 'Lagerbestand führen'),
    'Dokumentiert: track_stock bleibt Kernfeld (kein doppeltes lagergeführt-Merkmal)'
);
assertAp3(!str_contains($migBody, "'lagergefuehrt'"), 'Kein Merkmal-Code lagergefuehrt');
assertAp3(str_contains($migBody, 'ON DUPLICATE KEY UPDATE'), 'Seeds idempotent (ON DUPLICATE KEY UPDATE)');
assertAp3(str_contains($migBody, 'is_system'), 'Basisgruppen als System markiert');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp3(str_contains($runner, '163_article_property_base_seeds.sql'), 'MigrationRunner kennt 163');
assertAp3(str_contains($runner, 'hasArticlePropertyBaseSeeds'), 'Satisfaction-Heuristik AP3');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp3(str_contains($plan, '**AP3**'), 'Plan erwähnt AP3');
assertAp3(
    str_contains($plan, 'track_stock') || str_contains($plan, 'Lagerbestand führen'),
    'Plan dokumentiert Kernfeld vs. Merkmal Lagerung'
);

if (!Database::isConfigured()) {
    echo "SKIP: Live-Seed-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp3(ArticlePropertyRepository::tablesReady(), 'Eigenschafts-Tabellen bereit');

foreach ($requiredGroupCodes as $code) {
    $group = ArticlePropertyRepository::findGroupByCode($code);
    assertAp3($group !== null, "Gruppe {$code} in DB");
    assertAp3(!empty($group['is_system']), "Gruppe {$code} is_system");
    assertAp3(empty($group['instance_active']), "Gruppe {$code} default inaktiv");
}

$defsByCode = [];
foreach (ArticlePropertyRepository::listProperties(null, false) as $def) {
    $gCode = (string) ($def['group_code'] ?? '');
    $pCode = (string) ($def['code'] ?? '');
    $defsByCode[$gCode . '.' . $pCode] = $def;
}

$expect = [
    'allgemein.material' => 'text',
    'masse_gewicht.gewicht_netto_kg' => 'decimal',
    'masse_gewicht.laenge_mm' => 'decimal',
    'lagerung.lagerhinweis' => 'text',
    'lagerung.gefahrstoff' => 'boolean',
    'dienstleistung.dauer_minuten' => 'integer',
    'dienstleistung.vor_ort' => 'boolean',
];
foreach ($expect as $key => $type) {
    assertAp3(isset($defsByCode[$key]), "Definition {$key} in DB");
    assertAp3(
        (string) ($defsByCode[$key]['data_type'] ?? '') === $type,
        "Definition {$key} Typ {$type}"
    );
}

$activeOnly = ArticlePropertyRepository::listActiveDefinitions();
$seedActive = array_filter(
    $activeOnly,
    static fn (array $d): bool => in_array((string) ($d['group_code'] ?? ''), $requiredGroupCodes, true)
);
// Basisgruppen bleiben ohne Instanz-Aktivierung unsichtbar:
assertAp3(count($seedActive) === 0, 'Basis-Seeds ohne Aktivierung nicht in listActiveDefinitions');

echo "AP3 Selftest OK\n";
exit(0);
