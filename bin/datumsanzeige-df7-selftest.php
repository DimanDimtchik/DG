<?php
declare(strict_types=1);

/**
 * DF7: Guard gegen Roh- und US-Anzeige in FiBu-Views.
 * Speicherung, DATEV und ELSTER bleiben maschinell.
 */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

/**
 * @return list<string>
 */
function df7FibuViews(): array
{
    $files = [];
    foreach ([
        DG_ROOT . '/views/modules/buchhaltung-*.php',
        DG_ROOT . '/views/modules/registerkasse-*.php',
        DG_ROOT . '/views/partials/belege-*.php',
        DG_ROOT . '/views/print/*.php',
    ] as $pattern) {
        foreach (glob($pattern) ?: [] as $path) {
            $files[] = $path;
        }
    }
    foreach ([
        'views/modules/gutscheine.php',
        'views/modules/gutscheine-form.php',
        'views/modules/lohn-monatslauf.php',
        'views/settings/tab-company.php',
        'views/settings/tab-elster.php',
        'views/partials/accounting-period-filter.php',
        'views/partials/voucher-document-chain.php',
        'views/partials/datev-extf-booking-import.php',
    ] as $relative) {
        $files[] = DG_ROOT . '/' . $relative;
    }
    $files = array_values(array_unique($files));
    sort($files);

    return $files;
}

DateDisplay::setDateFormat(null);
DateDisplay::setTimeFormat(null);
DateDisplay::setDisplayTimezone(null);

ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'FiBu-Kalendertag ist TT.MM.JJJJ');
ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:59') === '03.04.2026 11:40', 'FiBu-Zeitstempel ist TT.MM.JJJJ HH:MM');
ok(DateDisplay::parseDateDe('04/03/2026') === null, 'US-Schrägstrich wird abgelehnt');
ok(DateDisplay::parseDateDe('03/04/2026') === null, 'TT/MM-Schrägstrich wird abgelehnt');
ok(DateDisplay::parseDateDe('03.04.2026') === '2026-04-03', 'TT.MM.JJJJ wird ISO');
ok(View::formatDateDeLabel('') === '—', 'leeres FiBu-Datum bleibt Strich');

DateDisplay::setDateFormat('j. F Y');
ok(DateDisplay::formatDate('2026-04-03') === '3. April 2026', 'Oberfläche darf den Monatsnamen zeigen');
ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'FiBu bleibt TT.MM.JJJJ trotz Oberflächenwahl');
ok(View::formatDateDeLabel('2026-04-03') === '03.04.2026', 'FiBu-Liste ignoriert die Oberflächenwahl');
DateDisplay::setDateFormat(null);

$views = df7FibuViews();
ok($views !== [], 'FiBu-Views für den Guard sind auffindbar');

$forbidden = [
    'type="date"' => 'Browser-Datumsfeld',
    "type='date'" => 'Browser-Datumsfeld',
    'type="datetime-local"' => 'Browser-Datum-Uhrzeit',
    "type='datetime-local'" => 'Browser-Datum-Uhrzeit',
    'm/d/Y' => 'US-Format',
    'n/j/Y' => 'US-Format',
    'MM/TT' => 'US-Hinweis',
    'TT/MM' => 'Schrägstrich-Hinweis',
    'JJJJ-MM-TT' => 'ISO-Hinweis für Endnutzer',
    'formatDateLabel(' => 'Oberflächenformat statt festem FiBu-Datum',
];

$dateKey = '/\b(voucher_date|payment_date|payment_due_date|transaction_date|entry_date|closing_date|batch_date|valid_until|disposed_at|acquisition_date|business_date|closed_at|executed_at|posting_date|expiry_date|delivery_date|bescheid_date|document_date|valid_from|valid_to|date_from|date_to|started_at|finished_at|opened_at|reqd_exec_date|certificate_expires_at)\b/';

foreach ($views as $path) {
    $relative = substr($path, strlen(DG_ROOT) + 1);
    ok(is_file($path), $relative . ' ist vorhanden');
    $source = (string) file_get_contents($path);
    foreach ($forbidden as $needle => $why) {
        ok(!str_contains($source, $needle), $relative . ' ohne ' . $why);
    }
    if ($relative !== 'views/modules/lohn-monatslauf.php') {
        ok(!str_contains($source, 'formatDateTimeLabel('), $relative . ' ohne Oberflächen-Zeitstempel');
    }
    if (str_contains($source, '$fmtDate') || str_contains($source, '$formatDate')) {
        ok(str_contains($source, 'formatDateDeLabel'), $relative . ' lokaler Datumshelfer bleibt TT.MM.JJJJ');
    }

    foreach (explode("\n", $source) as $index => $line) {
        if (!str_contains($line, '<?=') && !str_contains($line, 'echo ')) {
            continue;
        }
        if (preg_match($dateKey, $line) !== 1) {
            continue;
        }
        if (!str_contains($line, 'View::escape') && !str_contains($line, 'htmlspecialchars')) {
            continue;
        }
        $allowed = str_contains($line, 'formatDate')
            || str_contains($line, 'dateInputDe')
            || str_contains($line, 'inputValue')
            || str_contains($line, 'type="hidden"')
            || str_contains($line, 'urlencode')
            || str_contains($line, 'GiftVoucherLegal')
            || str_contains($line, '$fmtDate(')
            || str_contains($line, '$formatDate(');
        ok($allowed, $relative . ':' . ($index + 1) . ' zeigt kein Rohdatum');
    }
}

$company = (string) file_get_contents(DG_ROOT . '/views/settings/tab-company.php');
ok(str_contains($company, 'View::formatDateDeLabel($proofDate)'), 'Nachweisdatum der Firmendaten ist TT.MM.JJJJ');
ok(!str_contains($company, "(string) \$cur['document_date'] : 'hinterlegt'"), 'Nachweisdatum zeigt nicht den ISO-Rohwert');
ok(str_contains($company, "dateInputDe('proof[document_date]'"), 'Nachweisdatum wird deutsch eingegeben');

$invoice = (string) file_get_contents(DG_ROOT . '/views/modules/kdv-kunde-form.php');
ok(str_contains($invoice, "formatDateDeLabel((string) (\$invRow['voucher_date']"), 'Rechnungsdatum in der Kundenakte bleibt TT.MM.JJJJ');

$bankJs = (string) file_get_contents(DG_ROOT . '/assets/js/bankabgleich-match.js');
ok(str_contains($bankJs, 'dgDateDe.formatValue(item.voucher_date)'), 'Bank-Treffer formatiert das Belegdatum deutsch');
ok(!str_contains($bankJs, '|| item.voucher_date'), 'Bank-Treffer fällt nicht auf das ISO-Rohdatum zurück');

$belegJs = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-belege.js');
ok(str_contains($belegJs, 'dgDateDe.formatValue(dueDate)'), 'Fälligkeitsvorschau formatiert deutsch');
ok(!str_contains($belegJs, 'dueLabel || dueDate'), 'Fälligkeitsvorschau fällt nicht auf den Rohwert zurück');

$dateJs = (string) file_get_contents(DG_ROOT . '/assets/js/date-de.js');
ok(str_contains($dateJs, '(\\d{1,2})\\.(\\d{1,2})\\.(\\d{4})'), 'Browser-Helfer liest TT.MM.JJJJ');
ok(preg_match('/\d\{1,2\}\\\\?\//', $dateJs) !== 1, 'Browser-Helfer liest kein Schrägstrich-Datum');

$head = (string) file_get_contents(DG_ROOT . '/views/partials/head.php');
ok(str_contains($head, '/assets/js/date-de.js'), 'FiBu-Seiten laden den deutschen Datumshelfer');

$datev = (string) file_get_contents(DG_ROOT . '/src/Accounting/DatevExtfExporter.php');
ok(str_contains($datev, "date('Ymd'"), 'DATEV-Export bleibt maschinell');

$elster = (string) file_get_contents(DG_ROOT . '/src/Accounting/ElsterCertificateStorage.php');
ok(str_contains($elster, 'Ablaufdatum bitte als TT.MM.JJJJ angeben.'), 'ELSTER-Eingabe verlangt TT.MM.JJJJ');
ok(str_contains($elster, "createFromFormat('Y-m-d'"), 'ELSTER speichert das Ablaufdatum weiter ISO');

echo "Fertig.\n";
