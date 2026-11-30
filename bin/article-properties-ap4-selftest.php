<?php
declare(strict_types=1);

/**
 * AP4 Guard: optionale Branchenpaket-Seeds (Default inaktiv).
 *
 * Usage: php bin/article-properties-ap4-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp4(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migration = DG_ROOT . '/database/migrations/164_article_property_industry_seeds.sql';
assertAp4(is_readable($migration), 'Migration 164_article_property_industry_seeds.sql vorhanden');
$migBody = (string) file_get_contents($migration);

$requiredGroupCodes = ['gastronomie', 'kfz', 'pharma', 'elektronik', 'textil'];
foreach ($requiredGroupCodes as $code) {
    assertAp4(str_contains($migBody, "'" . $code . "'"), "Seed enthält Gruppe {$code}");
}

$requiredPropertyCodes = [
    'allergene',
    'kuehlpflicht',
    'haltbarkeit_tage',
    'alkohol_vol',
    'kennzeichen',
    'fin_vin',
    'kraftstoff',
    'hubraum_ccm',
    'pzn',
    'wirkstoff',
    'rezeptpflichtig',
    'darreichungsform',
    'spannung_v',
    'leistung_w',
    'schutzart_ip',
    'energieeffizienz',
    'groesse',
    'zusammensetzung',
    'pflegehinweis',
    'textil_typ',
];
foreach ($requiredPropertyCodes as $code) {
    assertAp4(str_contains($migBody, "'" . $code . "'"), "Seed enthält Merkmal {$code}");
}

assertAp4(str_contains($migBody, 'ON DUPLICATE KEY UPDATE'), 'Seeds idempotent (ON DUPLICATE KEY UPDATE)');
assertAp4(str_contains($migBody, 'is_system'), 'Branchengruppen als System markiert');
assertAp4(
    str_contains($migBody, 'default inaktiv') || str_contains($migBody, 'kein dg_instance_property_groups'),
    'Dokumentiert: Default inaktiv'
);
assertAp4(
    str_contains($migBody, "'select'") && str_contains($migBody, 'allowed_values_json'),
    'Select-Merkmale mit Auswahlwerten'
);

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp4(str_contains($runner, '164_article_property_industry_seeds.sql'), 'MigrationRunner kennt 164');
assertAp4(str_contains($runner, 'hasArticlePropertyIndustrySeeds'), 'Satisfaction-Heuristik AP4');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp4(str_contains($plan, '**AP4**'), 'Plan erwähnt AP4');
foreach ($requiredGroupCodes as $code) {
    assertAp4(str_contains($plan, $code), "Plan dokumentiert Gruppe {$code}");
}
assertAp4(
    str_contains($plan, 'Default inaktiv') || str_contains($plan, 'default inaktiv'),
    'Plan: Branchenpakete default inaktiv'
);

if (!Database::isConfigured()) {
    echo "SKIP: Live-Seed-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp4(ArticlePropertyRepository::tablesReady(), 'Eigenschafts-Tabellen bereit');

foreach ($requiredGroupCodes as $code) {
    $group = ArticlePropertyRepository::findGroupByCode($code);
    assertAp4($group !== null, "Gruppe {$code} in DB");
    assertAp4(!empty($group['is_system']), "Gruppe {$code} is_system");
    assertAp4(empty($group['instance_active']), "Gruppe {$code} default inaktiv");
}

$defsByCode = [];
foreach (ArticlePropertyRepository::listProperties(null, false) as $def) {
    $gCode = (string) ($def['group_code'] ?? '');
    $pCode = (string) ($def['code'] ?? '');
    $defsByCode[$gCode . '.' . $pCode] = $def;
}

$expect = [
    'gastronomie.allergene' => 'text',
    'gastronomie.kuehlpflicht' => 'boolean',
    'kfz.kraftstoff' => 'select',
    'kfz.fin_vin' => 'text',
    'pharma.pzn' => 'text',
    'pharma.rezeptpflichtig' => 'boolean',
    'elektronik.spannung_v' => 'decimal',
    'elektronik.energieeffizienz' => 'select',
    'textil.groesse' => 'text',
    'textil.textil_typ' => 'select',
];
foreach ($expect as $key => $type) {
    assertAp4(isset($defsByCode[$key]), "Definition {$key} in DB");
    assertAp4(
        (string) ($defsByCode[$key]['data_type'] ?? '') === $type,
        "Definition {$key} Typ {$type}"
    );
}

$kraftstoffAllowed = $defsByCode['kfz.kraftstoff']['allowed_values'] ?? [];
assertAp4(
    is_array($kraftstoffAllowed) && in_array('Diesel', $kraftstoffAllowed, true),
    'kfz.kraftstoff hat Auswahlwerte'
);

$activeOnly = ArticlePropertyRepository::listActiveDefinitions();
$seedActive = array_filter(
    $activeOnly,
    static fn (array $d): bool => in_array((string) ($d['group_code'] ?? ''), $requiredGroupCodes, true)
);
assertAp4(count($seedActive) === 0, 'Branchen-Seeds ohne Aktivierung nicht in listActiveDefinitions');

echo "AP4 Selftest OK\n";
exit(0);
