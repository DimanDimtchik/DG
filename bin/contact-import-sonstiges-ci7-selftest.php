<?php
declare(strict_types=1);

/**
 * CI7: Dauerhaftes Sonstiges-Staging (Datei) + Attention-Flag (ohne Live-DB).
 *
 * Usage: php bin/contact-import-sonstiges-ci7-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi7(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$tmpDir = sys_get_temp_dir() . '/dg-ci7-staging-' . bin2hex(random_bytes(4));
assertCi7(@mkdir($tmpDir, 0750, true) || is_dir($tmpDir), 'Temp-Verzeichnis');
$tmpFile = $tmpDir . '/sonstiges-staging.json';
ContactImportSonstigesNumbers::setStagingPathOverride($tmpFile);
ContactImportSonstigesNumbers::clearStaging();

assertCi7(!is_file($tmpFile), 'kein Staging-File nach clear');
assertCi7(ContactImportSonstigesNumbers::getStaging() === null, 'getStaging leer');
assertCi7(!ContactImportSonstigesNumbers::hasOpenImportAttention(), 'keine Attention ohne Staging');

$staging = [
    'created_at' => date('c'),
    'source' => 'other',
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Otto Test',
            'payload' => [
                'customer_number' => 'K-100201',
                'supplier_number' => 'L-70001',
                'contact_role' => 'dg_kunde',
            ],
            'remaps' => [
                ['kind' => 'customer', 'alt' => '112233', 'neu' => 'K-100201'],
            ],
            'staff_suspect' => false,
        ],
    ],
    'remaps' => [
        [
            'row' => 2,
            'display_name' => 'Otto Test',
            'kind' => 'customer',
            'alt' => '112233',
            'neu' => 'K-100201',
            // offen = kein accepted
        ],
    ],
    'conflicts' => [],
    'create_calendar_requested' => false,
];

ContactImportSonstigesNumbers::storeStaging($staging);
assertCi7(is_file($tmpFile), 'Staging-Datei geschrieben');
$loaded = ContactImportSonstigesNumbers::getStaging();
assertCi7(is_array($loaded), 'getStaging liest Datei');
assertCi7((string) ($loaded['proposals'][0]['display_name'] ?? '') === 'Otto Test', 'Name aus Datei');
assertCi7(ContactImportSonstigesNumbers::hasOpenImportAttention(), 'Attention bei offenem Remap');
assertCi7(ContactImportSonstigesNumbers::remapReviewRows($loaded) !== [], 'Remap-Liste aus Datei');

// Simulierter „PC aus“: neuer PHP-Prozess-Äquivalent = Override behalten, Session egal
$again = ContactImportSonstigesNumbers::getStaging();
assertCi7(is_array($again), 'Staging überlebt erneutes Lesen');
assertCi7(ContactImportSonstigesNumbers::hasOpenImportAttention(), 'Attention bleibt');

ContactImportSonstigesNumbers::clearStaging();
assertCi7(!is_file($tmpFile), 'Datei nach clear weg');
assertCi7(!ContactImportSonstigesNumbers::hasOpenImportAttention(), 'Attention nach clear aus');

$css = (string) file_get_contents(DG_ROOT . '/assets/css/dg.css');
assertCi7(str_contains($css, '.dg-sidebar__attention'), 'CSS Attention-Quadrat');
assertCi7(str_contains($css, 'var(--dg-warning)'), 'Attention nutzt Warning-Token');

$sidebar = (string) file_get_contents(DG_ROOT . '/views/partials/sidebar-section.php');
assertCi7(str_contains($sidebar, 'dg-sidebar__attention'), 'Sidebar rendert Attention');

$menu = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');
assertCi7(str_contains($menu, 'hasOpenImportAttention'), 'MenuRegistry prüft Attention');

ContactImportSonstigesNumbers::setStagingPathOverride(null);
@rmdir($tmpDir);

echo "CI7 Selftest bestanden.\n";
exit(0);
