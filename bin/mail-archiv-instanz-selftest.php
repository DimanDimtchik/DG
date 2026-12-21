<?php
declare(strict_types=1);

/**
 * Mail-Archiv schreibt und liest unter DG_STORAGE, nicht unter dem Codebaum.
 *
 * Usage: php bin/mail-archiv-instanz-selftest.php
 */

$root = dirname(__DIR__);
$instanceStorage = sys_get_temp_dir() . '/dg-mail-instanz-' . bin2hex(random_bytes(4));
mkdir($instanceStorage, 0755, true);

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', $instanceStorage);
}
require $root . '/src/autoload.php';

function assertMailArchiv(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function mailArchivCleanup(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            mailArchivCleanup($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$relative = 'storage/mail/sent/2026/12/21/42.eml';
$absolute = MailArchiveStorage::absolutePath($relative);
assertMailArchiv(
    $absolute === rtrim(DG_STORAGE, '/') . '/mail/sent/2026/12/21/42.eml',
    'absoluter Pfad liegt unter DG_STORAGE'
);
assertMailArchiv(
    !str_starts_with($absolute, rtrim(DG_ROOT, '/') . '/'),
    'absoluter Pfad liegt nicht unter dem Codebaum'
);

$saved = MailArchiveStorage::save(42, "From: test@example.invalid\r\n\r\nTEST Mustermail\r\n");
$savedAbsolute = MailArchiveStorage::absolutePath($saved['path']);
assertMailArchiv(is_file($savedAbsolute), 'gesendete Kopie liegt in der Instanz');
assertMailArchiv(
    str_starts_with($savedAbsolute, rtrim(DG_STORAGE, '/') . '/mail/sent/'),
    'gesendete Kopie unter Instanz-mail/sent'
);
assertMailArchiv(
    !str_starts_with($savedAbsolute, rtrim(DG_ROOT, '/') . '/storage/mail/'),
    'gesendete Kopie liegt nicht im Codebaum'
);

$inbound = MailArchiveStorage::saveInbound(7, "From: kunde@example.invalid\r\n\r\nTEST Eingang\r\n");
$inboundAbsolute = MailArchiveStorage::absolutePath($inbound['path']);
assertMailArchiv(is_file($inboundAbsolute), 'Eingangskopie liegt in der Instanz');
assertMailArchiv(
    str_starts_with($inboundAbsolute, rtrim(DG_STORAGE, '/') . '/mail/inbox/'),
    'Eingangskopie unter Instanz-mail/inbox'
);

$offerSrc = (string) file_get_contents($root . '/src/Accounting/OfferAcceptanceMailService.php');
assertMailArchiv(
    str_contains($offerSrc, 'MailArchiveStorage::absolutePath($storagePath)'),
    'Angebotsannahme liest das Archiv über den Instanzpfad'
);
assertMailArchiv(
    !str_contains($offerSrc, "DG_ROOT . '/' . ltrim(\$storagePath"),
    'Angebotsannahme liest das Archiv nicht mehr über den Codebaum'
);

$rejected = false;
try {
    MailArchiveStorage::absolutePath('storage/mail/../secret.eml');
} catch (InvalidArgumentException) {
    $rejected = true;
}
assertMailArchiv($rejected, 'Pfad mit .. wird abgelehnt');

mailArchivCleanup($instanceStorage);

echo "mail-archiv-instanz-selftest: OK\n";
