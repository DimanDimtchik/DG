<?php
declare(strict_types=1);

/**
 * JSON-Kataloge für freies Poedit als Gettext schreiben und zurücklesen.
 *
 *   php bin/crm-locale-po.php export
 *   php bin/crm-locale-po.php import
 */

$root = dirname(__DIR__);
$command = $argv[1] ?? '';
if (!in_array($command, ['export', 'import'], true)) {
    fwrite(STDERR, "Aufruf: php bin/crm-locale-po.php export|import\n");
    exit(1);
}

/**
 * @return array<string, array<string, string>> file => key => text
 */
function crm_locale_files(string $root, string $locale): array
{
    $dir = $root . '/locales/' . $locale;
    $out = [];
    $files = glob($dir . '/*.json') ?: [];
    sort($files, SORT_STRING);
    foreach ($files as $file) {
        $raw = file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            continue;
        }
        $flat = [];
        crm_locale_flatten($data, '', $flat);
        $out[basename($file)] = $flat;
    }

    return $out;
}

/**
 * @param array<mixed> $data
 * @param array<string, string> $out
 */
function crm_locale_flatten(array $data, string $prefix, array &$out): void
{
    foreach ($data as $key => $value) {
        if (!is_string($key) && !is_int($key)) {
            continue;
        }
        $key = (string) $key;
        if ($key === '' || str_starts_with($key, '_')) {
            continue;
        }
        $path = $prefix === '' ? $key : $prefix . '.' . $key;
        if (is_array($value)) {
            crm_locale_flatten($value, $path, $out);
            continue;
        }
        if (is_string($value) || is_numeric($value)) {
            $out[$path] = (string) $value;
        }
    }
}

function crm_po_escape(string $text): string
{
    return str_replace(
        ["\\", "\"", "\n", "\r", "\t"],
        ["\\\\", "\\\"", "\\n", "\\r", "\\t"],
        $text
    );
}

function crm_po_unescape(string $text): string
{
    return stripcslashes($text);
}

/**
 * @param array<string, string> $german
 * @param array<string, string> $translated
 */
function crm_po_write(string $path, string $language, array $german, array $translated): void
{
    $lines = [
        'msgid ""',
        'msgstr ""',
        '"Project-Id-Version: DG CRM\\n"',
        '"Language: ' . $language . '\\n"',
        '"MIME-Version: 1.0\\n"',
        '"Content-Type: text/plain; charset=UTF-8\\n"',
        '"Content-Transfer-Encoding: 8bit\\n"',
        '',
    ];
    ksort($german, SORT_STRING);
    foreach ($german as $key => $source) {
        $lines[] = '#. ' . $key;
        $lines[] = 'msgctxt "' . crm_po_escape($key) . '"';
        $lines[] = 'msgid "' . crm_po_escape($source) . '"';
        $lines[] = 'msgstr "' . crm_po_escape((string) ($translated[$key] ?? '')) . '"';
        $lines[] = '';
    }
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "Ordner fehlt: {$dir}\n");
        exit(1);
    }
    file_put_contents($path, implode("\n", $lines));
}

/**
 * @return array<string, string>
 */
function crm_po_read(string $path): array
{
    $raw = file_get_contents($path);
    if (!is_string($raw)) {
        fwrite(STDERR, "PO fehlt: {$path}\n");
        exit(1);
    }
    $entries = [];
    $ctxt = null;
    $mode = null;
    $buf = '';
    $flush = static function () use (&$entries, &$ctxt, &$mode, &$buf): void {
        if ($mode === 'msgstr' && is_string($ctxt) && $ctxt !== '') {
            $entries[$ctxt] = $buf;
        }
        $buf = '';
    };
    foreach (preg_split("/\r\n|\n|\r/", $raw) ?: [] as $line) {
        if (preg_match('/^msgctxt "(.*)"$/', $line, $m) === 1) {
            $flush();
            $ctxt = crm_po_unescape($m[1]);
            $mode = 'msgctxt';
            continue;
        }
        if (preg_match('/^msgid "(.*)"$/', $line, $m) === 1) {
            $mode = 'msgid';
            $buf = crm_po_unescape($m[1]);
            continue;
        }
        if (preg_match('/^msgstr "(.*)"$/', $line, $m) === 1) {
            $mode = 'msgstr';
            $buf = crm_po_unescape($m[1]);
            continue;
        }
        if (preg_match('/^"(.*)"$/', $line, $m) === 1 && $mode === 'msgstr') {
            $buf .= crm_po_unescape($m[1]);
        }
    }
    $flush();

    return $entries;
}

$deFiles = crm_locale_files($root, 'de');
$enFiles = crm_locale_files($root, 'en');
$german = [];
$english = [];
foreach ($deFiles as $flat) {
    $german = array_merge($german, $flat);
}
foreach ($enFiles as $flat) {
    $english = array_merge($english, $flat);
}

if ($command === 'export') {
    crm_po_write($root . '/locales/po/crm.pot', 'de', $german, $german);
    crm_po_write($root . '/locales/po/en.po', 'en', $german, $english);
    echo "PO geschrieben: locales/po/crm.pot und locales/po/en.po\n";
    exit(0);
}

$imported = crm_po_read($root . '/locales/po/en.po');
foreach ($deFiles as $file => $flat) {
    $next = [];
    foreach ($flat as $key => $germanText) {
        $text = (string) ($imported[$key] ?? '');
        $next[$key] = $text !== '' ? $text : (string) ($enFiles[$file][$key] ?? '');
        if ($next[$key] === '') {
            unset($next[$key]);
        }
    }
    ksort($next, SORT_STRING);
    $json = json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        fwrite(STDERR, "JSON fehlgeschlagen: {$file}\n");
        exit(1);
    }
    file_put_contents($root . '/locales/en/' . $file, $json . "\n");
}
echo "Englischer Katalog aus locales/po/en.po übernommen.\n";
