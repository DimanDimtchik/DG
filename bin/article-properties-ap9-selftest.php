<?php
declare(strict_types=1);

/**
 * AP9 Gesamtwächter: ruft AP9a–AP9g Selftests auf.
 *
 * Usage: php bin/article-properties-ap9-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

$tests = [
    'article-properties-ap9a-selftest.php',
    'article-properties-ap9b-selftest.php',
    'article-properties-ap9c-selftest.php',
    'article-properties-ap9d-selftest.php',
    'article-properties-ap9e-selftest.php',
    'article-properties-ap9f-selftest.php',
];

foreach ($tests as $script) {
    $path = DG_ROOT . '/bin/' . $script;
    if (!is_readable($path)) {
        fwrite(STDERR, "FEHLER: fehlt {$script}\n");
        exit(1);
    }
    echo "=== {$script} ===\n";
    passthru('php ' . escapeshellarg($path), $code);
    if ($code !== 0) {
        fwrite(STDERR, "FEHLER: {$script} exit {$code}\n");
        exit($code > 0 ? $code : 1);
    }
    echo "\n";
}

$audit = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockPlaceAuditService.php');
if (!str_contains($audit, "'lot' => self::auditLot") && !str_contains($audit, 'auditLot')) {
    fwrite(STDERR, "FEHLER: Platz-Check ohne auditLot\n");
    exit(1);
}
if (!str_contains($audit, 'publicLots') || !str_contains($audit, 'lot_code')) {
    fwrite(STDERR, "FEHLER: Audit ohne Lot-Anzeige\n");
    exit(1);
}

$js = (string) file_get_contents(DG_ROOT . '/assets/js/lager-audit.js');
if (!str_contains($js, 'Chargen / Serien') || !str_contains($js, 'lot_expiry_date')) {
    fwrite(STDERR, "FEHLER: lager-audit.js ohne Charge/MHD\n");
    exit(1);
}

$lager = (string) file_get_contents(DG_ROOT . '/docs/LAGER-WIRTSCHAFT.md');
if (!str_contains($lager, 'AP9a–g') && !str_contains($lager, 'AP9')) {
    fwrite(STDERR, "FEHLER: LAGER-WIRTSCHAFT ohne AP9\n");
    exit(1);
}

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
if (!str_contains($plan, 'AP9a–g ✅') && !str_contains($plan, '[x] AP9a–g')) {
    fwrite(STDERR, "FEHLER: Plan AP9 nicht als erledigt markiert\n");
    exit(1);
}

echo "OK: AP9g Audit/Docs\n";
echo "\nAP9 Gesamtwächter OK\n";
exit(0);
