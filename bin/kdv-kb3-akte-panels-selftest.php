<?php
declare(strict_types=1);

/**
 * KB3: KDV-Kundenakte hat die sieben Panel-Blöcke, keine CRM-Versionszeile.
 *
 * Usage: php bin/kdv-kb3-akte-panels-selftest.php
 */

$root = dirname(__DIR__);

function kb3_ok(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$formPath = $root . '/views/modules/kdv-kunde-form.php';
kb3_ok(is_readable($formPath), 'views/modules/kdv-kunde-form.php lesbar');
$src = (string) file_get_contents($formPath);

$panels = [
    'Stammdaten' => 'kdv-akte-stammdaten',
    'Instanz' => 'kdv-akte-instanz',
    'Pflichtlücken' => 'kdv-akte-pflichtluecken',
    'Lizenz' => 'kdv-akte-lizenz',
    'Rechnungen' => 'kdv-akte-rechnungen',
    'Kommunikation' => 'kdv-akte-kommunikation',
    'Support' => 'kdv-akte-support',
];

foreach ($panels as $label => $id) {
    kb3_ok(
        str_contains($src, 'id="' . $id . '"') && preg_match('/<h2>\s*' . preg_quote($label, '/') . '\s*<\/h2>/u', $src) === 1,
        "Panel „{$label}“ mit id={$id}"
    );
}

kb3_ok(str_contains($src, 'Kundenakte'), 'Seitentitel Kundenakte');
kb3_ok(!preg_match('/CRM-Version/u', $src), 'Keine CRM-Versionszeile in der Akte');
kb3_ok(!str_contains($src, 'KB3'), 'View ohne Plan-Code KB3');
// KB4 füllt Pflichtlücken — übrig: Rechnungen, Kommunikation, Support (mind. 3× „folgt“)
kb3_ok(substr_count($src, '>folgt<') >= 3, 'Leerhinweise „folgt“ für noch leere Panels');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb3_ok(str_contains($indexSrc, "'Kundenakte'"), 'index.php Titel Kundenakte bei edit');

echo "KB3 Akte-Panels Selftest bestanden.\n";
