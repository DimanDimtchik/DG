#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * SP4 — Shop Provision-Fail Retry-Worker (CLI/Cron).
 *
 * Liest pending-Einträge aus shop/storage/stripe-provision-fail-queue.json,
 * ruft erneut die KDV-Provision auf (Idempotenz NP6), setzt done/failed.
 *
 * Usage:
 *   php bin/shop-provision-fail-retry.php
 *   php bin/shop-provision-fail-retry.php --dry-run
 *   php bin/shop-provision-fail-retry.php --limit=20
 *
 * Cron-Beispiel (alle 5 Min.):
 *   every-5-min: php /path/to/bin/shop-provision-fail-retry.php >> /var/log/shop-provision-fail-retry.log 2>&1
 *
 * Kein Stripe-Live nötig. Secrets bleiben in stripe.local.php.
 *
 * @see docs/SHOP-PROVISION-FAIL-REST-PLAN.md SP4
 */

$root = dirname(__DIR__);
if (!defined('SHOP_ROOT')) {
    define('SHOP_ROOT', $root . '/shop');
}

require_once SHOP_ROOT . '/src/ShopApp.php';
require_once SHOP_ROOT . '/src/ShopMaintenance.php';
require_once SHOP_ROOT . '/src/ShopStripe.php';

$argvList = array_slice($argv ?? [], 1);
$dryRun = false;
$limit = 50;
$help = false;

foreach ($argvList as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
        continue;
    }
    if ($arg === '--help' || $arg === '-h') {
        $help = true;
        continue;
    }
    if (str_starts_with($arg, '--limit=')) {
        $limit = max(1, (int) substr($arg, 8));
        continue;
    }
    if ($arg === '--limit' || $arg === '-n') {
        fwrite(STDERR, "Bitte --limit=N verwenden.\n");
        exit(2);
    }
    fwrite(STDERR, "Unbekanntes Argument: {$arg}\n");
    exit(2);
}

if ($help) {
    echo "Shop Provision-Fail Retry-Worker\n\n"
        . "  php bin/shop-provision-fail-retry.php [--dry-run] [--limit=N]\n\n"
        . "  --dry-run   Nur fällige Einträge auflisten, nichts schreiben\n"
        . "  --limit=N   Max. Einträge pro Lauf (Default 50)\n";
    exit(0);
}

ShopApp::boot();

$summary = ShopStripe::retryPendingProvisionFails($limit, $dryRun);

$line = json_encode([
    'at' => date('c'),
    'dry_run' => !empty($summary['dry_run']),
    'scanned' => (int) ($summary['scanned'] ?? 0),
    'due' => (int) ($summary['due'] ?? 0),
    'processed' => (int) ($summary['processed'] ?? 0),
    'done' => (int) ($summary['done'] ?? 0),
    'failed' => (int) ($summary['failed'] ?? 0),
    'deferred' => (int) ($summary['deferred'] ?? 0),
], JSON_UNESCAPED_UNICODE);

echo $line . "\n";

if ($dryRun && !empty($summary['results']) && is_array($summary['results'])) {
    foreach ($summary['results'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $keys = is_array($row['keys'] ?? null) ? $row['keys'] : [];
        $primary = (string) ($keys[0] ?? '');
        echo '  would_retry ' . $primary
            . ' attempts=' . (int) ($row['attempts'] ?? 0)
            . ' error=' . substr((string) ($row['error'] ?? ''), 0, 80)
            . "\n";
    }
}

exit(0);
