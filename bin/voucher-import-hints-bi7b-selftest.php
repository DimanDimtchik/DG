<?php
declare(strict_types=1);

/**
 * BI7b — Selftest: Install- und Belege-Hinweistexte teilen dieselbe Review-Phrase.
 * Ohne Live-DB.
 *
 * Usage: php bin/voucher-import-hints-bi7b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK: {$msg}\n";
        return;
    }
    echo "FAIL: {$msg}\n";
    $fail++;
};

$phrase = VoucherDraftImportService::userPhraseReviewDrafts();
$ok($phrase === 'Importierte Entwürfe prüfen', 'kanonische Phrase');
$ok(!str_contains($phrase, 'BI7'), 'keine Plan-Codes in Phrase');

$msg3 = VoucherDraftImportService::userMessageDraftsCreated(3);
$ok(str_contains($msg3, $phrase), 'Erfolgsmeldung enthält Phrase');
$ok(str_starts_with($msg3, '3 Beleg-Entwürfe angelegt'), 'Erfolgsmeldung Zähler');
$ok(VoucherDraftImportService::userMessageDraftsCreated(0) === 'Keine Beleg-Entwürfe angelegt.', 'Leermeldung');

$partial = VoucherDraftImportService::userMessageDraftsPartial(2, 1);
$ok(str_contains($partial, $phrase), 'Teilmeldung enthält Phrase');
$ok(str_contains($partial, 'übersprungen'), 'Teilmeldung übersprungen');

$installSrc = (string) file_get_contents(DG_ROOT . '/bin/install.php');
$ok(str_contains($installSrc, 'VoucherDraftImportService::userPhraseReviewDrafts'), 'Install-UI nutzt Phrase');
$ok(str_contains($installSrc, 'VoucherFileStorage::acceptAttribute'), 'Install accept = FileStorage');
$ok(!str_contains($installSrc, 'späteren Version'), 'kein veralteter „später“-Hinweis');
$ok(!str_contains($installSrc, '.tif'), 'kein TIFF-Accept mehr');

$belegeSrc = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php');
$ok(str_contains($belegeSrc, 'VoucherDraftImportService::userPhraseReviewDrafts'), 'Belege-UI nutzt Phrase');
$ok(str_contains($belegeSrc, 'ohne automatische Buchung'), 'Belege: ohne automatische Buchung');
$ok(str_contains($belegeSrc, 'aus dem Beleg-Import'), 'Banner: Beleg-Import');

$reviewSrc = (string) file_get_contents(DG_ROOT . '/views/partials/belege-import-review.php');
$ok(str_contains($reviewSrc, 'VoucherDraftImportService::userPhraseReviewDrafts'), 'Review-Titel aus Phrase');
$ok(str_contains($reviewSrc, 'ohne automatische Buchung'), 'Review: ohne automatische Buchung');

$queue = InstallImportQueue::TYPES[InstallImportQueue::TYPE_VOUCHERS]['description'] ?? '';
$ok(str_contains((string) $queue, $phrase), 'Install-Queue-Beschreibung Phrase');

$importerSrc = (string) file_get_contents(DG_ROOT . '/src/Install/InstallVoucherImporter.php');
$ok(str_contains($importerSrc, 'userMessageDraftsCreated'), 'Installer nutzt gemeinsame Meldung');
$ok(!str_contains($importerSrc, 'unter Belege prüfen'), 'keine alte Install-Meldung');

$serviceSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDraftImportService.php');
$ok(str_contains($serviceSrc, 'userMessageDraftsCreated'), 'CRM-Service nutzt gemeinsame Meldung');
$ok(!str_contains($serviceSrc, 'unter Belege prüfen und vervollständigen'), 'keine alte CRM-Meldung');

if ($fail > 0) {
    fwrite(STDERR, "voucher-import-hints-bi7b-selftest FAILED ({$fail})\n");
    exit(1);
}
echo "voucher-import-hints-bi7b-selftest OK (BI7b)\n";
exit(0);
