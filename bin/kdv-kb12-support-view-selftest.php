<?php
declare(strict_types=1);

/**
 * KB12 — Panel Support: Button „Support-Ansicht öffnen“ + URL-Auflösung.
 *
 *   php bin/kdv-kb12-support-view-selftest.php
 *
 * Offline: kein Live-HTTP, keine DB nötig.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB12
 */

$root = dirname(__DIR__);
$fail = 0;

function kb12_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

require $root . '/src/Kdv/KdvSupportViewService.php';

// ── Quelltext-Guards ────────────────────────────────────────────

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb12_ok(str_contains($formSrc, 'id="kdv-akte-support"'), 'Panel Support vorhanden');
kb12_ok(str_contains($formSrc, 'Support-Ansicht öffnen'), 'Button-Label vorhanden');
kb12_ok(str_contains($formSrc, 'dg-button dg-button--primary'), 'Katalog-Button primary');
kb12_ok(str_contains($formSrc, 'target="_blank"'), 'Neuer Tab');
kb12_ok(str_contains($formSrc, 'kdvSupportView'), 'View nutzt kdvSupportView');
kb12_ok(str_contains($formSrc, 'Bildschirm zuschauen'), 'Hilfetext unter Button');
kb12_ok(!preg_match('/kdv-akte-support[\s\S]{0,400}folgt/', $formSrc), 'Panel Support nicht mehr „folgt“');
kb12_ok(!str_contains($formSrc, 'KB12'), 'Formular ohne Plan-Code KB12');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb12_ok(str_contains($indexSrc, 'KdvSupportViewService::buildForCustomer'), 'index.php lädt Support-View');
kb12_ok(str_contains($indexSrc, "'kdvSupportView'"), 'compact enthält kdvSupportView');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb12_ok(str_contains($autoSrc, 'KdvSupportViewService'), 'Autoload-Eintrag');

$configSrc = (string) file_get_contents($root . '/src/Kdv/KdvConfig.php');
kb12_ok(str_contains($configSrc, 'function supportViewUrl'), 'KdvConfig::supportViewUrl');

$planSrc = (string) file_get_contents($root . '/docs/KDV-BETREIBER-REST-PLAN.md');
kb12_ok(str_contains($planSrc, '### KB12 Spec'), 'Spec-Absatz im Plan');
kb12_ok(str_contains($planSrc, 'self-host'), 'Spec nennt self-host');
kb12_ok(str_contains($planSrc, 'Cloud-Key-SaaS') || str_contains($planSrc, 'Cloud-API-Key'), 'Spec schließt Cloud-Key-SaaS aus');

// ── URL-Auflösung ───────────────────────────────────────────────

kb12_ok(
    KdvSupportViewService::DEFAULT_URL === '/app?page=support-zuschauen',
    'DEFAULT_URL Platzhalter'
);

kb12_ok(
    KdvSupportViewService::normalizeUrl('/app?page=support-zuschauen') === '/app?page=support-zuschauen',
    'normalize: relativer App-Pfad'
);
kb12_ok(
    KdvSupportViewService::normalizeUrl('https://example.test/support') === 'https://example.test/support',
    'normalize: https'
);
kb12_ok(KdvSupportViewService::normalizeUrl('javascript:alert(1)') === '', 'normalize: javascript abgelehnt');
kb12_ok(KdvSupportViewService::normalizeUrl('//evil.test') === '', 'normalize: protocol-relative abgelehnt');
kb12_ok(KdvSupportViewService::normalizeUrl('') === '', 'normalize: leer');

$defaulted = KdvSupportViewService::buildForCustomer(null);
kb12_ok(($defaulted['url'] ?? '') === KdvSupportViewService::DEFAULT_URL, 'ohne Kunde → Default-URL');
kb12_ok(($defaulted['source'] ?? '') === 'default', 'ohne Kunde → source default');

$fromNotes = KdvSupportViewService::buildForCustomer([
    'notes' => json_encode([
        'support_view_url' => 'https://support.example.test/view',
        'auto_subdomain' => true,
    ], JSON_UNESCAPED_UNICODE),
]);
kb12_ok(($fromNotes['url'] ?? '') === 'https://support.example.test/view', 'Kunde notes → URL');
kb12_ok(($fromNotes['source'] ?? '') === 'customer', 'Kunde notes → source customer');

$plainNotes = KdvSupportViewService::buildForCustomer([
    'notes' => 'Freitext ohne JSON',
]);
kb12_ok(($plainNotes['source'] ?? '') === 'default', 'Freitext-Notizen → Default');

if ($fail > 0) {
    fwrite(STDERR, "KB12 Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "KB12 Selftest: OK\n";
exit(0);
