<?php
declare(strict_types=1);

/**
 * Baut aus einer Lexware-Kontakte.csv eine Sonstiges-Fallen-Datei (CI3–CI5).
 *
 * Usage:
 *   php bin/build-kontakte-sonstiges-fallen.php "C:\Users\User\Downloads\Kontakte.csv" "C:\Users\User\Downloads\Kontakte-sonstiges-fallen.csv"
 */

if ($argc < 3) {
    fwrite(STDERR, "Usage: php bin/build-kontakte-sonstiges-fallen.php <quelle.csv> <ziel.csv>\n");
    exit(1);
}

$src = $argv[1];
$dst = $argv[2];
if (!is_file($src)) {
    fwrite(STDERR, "Quelle fehlt: {$src}\n");
    exit(1);
}

$fh = fopen($src, 'rb');
if ($fh === false) {
    fwrite(STDERR, "Kann Quelle nicht lesen.\n");
    exit(1);
}
$bom = fread($fh, 3);
if ($bom !== "\xEF\xBB\xBF") {
    rewind($fh);
}
$header = fgetcsv($fh, 0, ';', '"', '\\');
if ($header === false) {
    fwrite(STDERR, "Kein Header.\n");
    exit(1);
}
$header = array_map(static fn ($h) => trim((string) $h), $header);

$rows = [];
while (($line = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
    if (count(array_filter($line, static fn ($c) => trim((string) $c) !== '')) === 0) {
        continue;
    }
    // Zeile auf Header-Länge bringen
    if (count($line) < count($header)) {
        $line = array_pad($line, count($header), '');
    } elseif (count($line) > count($header)) {
        $line = array_slice($line, 0, count($header));
    }
    $rows[] = $line;
}
fclose($fh);

$col = static function (array $header, string $name): int {
    foreach ($header as $i => $h) {
        if (mb_strtolower($h, 'UTF-8') === mb_strtolower($name, 'UTF-8')) {
            return (int) $i;
        }
    }
    throw new RuntimeException('Spalte fehlt: ' . $name);
};

$iKd = $col($header, 'Kundennummer');
$iLief = $col($header, 'Lieferantennummer');
$iFirma = $col($header, 'Firmenname');
$iAnrede = $col($header, 'Anrede');
$iKontakt = $col($header, 'Kontakt');
$iVor = $col($header, 'Vorname');
$iNach = $col($header, 'Nachname');
$iMail = $col($header, 'E-Mail (Geschäftlich 1)');
$iStrasse = $col($header, 'Straße (Rechnungsadresse 1)');
$iOrt = $col($header, 'Ort (Rechnungsadresse 1)');
$iPlz = $col($header, 'PLZ (Rechnungsadresse 1)');
$iLand = $col($header, 'Land (Rechnungsadresse 1)');

// Rolle-Spalte anhängen (für MA-Verdacht)
if (!in_array('Rolle', $header, true)) {
    $header[] = 'Rolle';
}
$iRolle = count($header) - 1;
foreach ($rows as &$r) {
    if (count($r) < count($header)) {
        $r = array_pad($r, count($header), '');
    }
    $r[$iRolle] = '';
}
unset($r);

$blank = array_fill(0, count($header), '');

$make = static function (
    array $template,
    int $iKd,
    int $iLief,
    int $iFirma,
    int $iAnrede,
    int $iKontakt,
    int $iVor,
    int $iNach,
    int $iMail,
    int $iStrasse,
    int $iOrt,
    int $iPlz,
    int $iLand,
    int $iRolle,
    string $kd,
    string $lief,
    string $firma,
    string $mail,
    string $rolle = '',
    string $vor = '',
    string $nach = ''
): array {
    $row = $template;
    $row[$iKd] = $kd;
    $row[$iLief] = $lief;
    $row[$iFirma] = $firma;
    $row[$iAnrede] = $firma !== '' ? 'Firma' : 'Herr';
    $row[$iKontakt] = $firma !== '' ? $firma : trim($vor . ' ' . $nach);
    $row[$iVor] = $vor;
    $row[$iNach] = $nach;
    $row[$iMail] = $mail;
    $row[$iStrasse] = 'Fallenweg 1';
    $row[$iOrt] = 'Schweinfurt';
    $row[$iPlz] = '97421';
    $row[$iLand] = 'DE';
    $row[$iRolle] = $rolle;

    return $row;
};

$traps = [];

// 1) Format-fremd → Remap-Liste (CI3): Instanz nutzt reine Ziffern, Prefix/Text passt nicht
$traps[] = $make(
    $blank, $iKd, $iLief, $iFirma, $iAnrede, $iKontakt, $iVor, $iNach, $iMail, $iStrasse, $iOrt, $iPlz, $iLand, $iRolle,
    'ALT-998877', 'LIEF-XYZ', 'FALLEN Format-fremd GmbH', 'fallen.format@demo-import.ganz-om.invalid'
);

// 2) Beide Nummern fehlen → Kreis (kein Remap, aber Nummern werden vergeben)
$traps[] = $make(
    $blank, $iKd, $iLief, $iFirma, $iAnrede, $iKontakt, $iVor, $iNach, $iMail, $iStrasse, $iOrt, $iPlz, $iLand, $iRolle,
    '', '', 'FALLEN Ohne Nummern KG', 'fallen.ohnenr@demo-import.ganz-om.invalid'
);

// 3) Nur fremde KdNr, LiefNr leer
$traps[] = $make(
    $blank, $iKd, $iLief, $iFirma, $iAnrede, $iKontakt, $iVor, $iNach, $iMail, $iStrasse, $iOrt, $iPlz, $iLand, $iRolle,
    'K-999001', '', 'FALLEN Nur-fremde-KdNr UG', 'fallen.nurkd@demo-import.ganz-om.invalid'
);

// 4) Datei-Konflikt: gleiche Kundennummer wie erste Abele-Zeile (10297), andere Firma/E-Mail
$traps[] = $make(
    $blank, $iKd, $iLief, $iFirma, $iAnrede, $iKontakt, $iVor, $iNach, $iMail, $iStrasse, $iOrt, $iPlz, $iLand, $iRolle,
    '10297', '70999', 'FALLEN Konflikt gleiche KdNr', 'fallen.konflikt@demo-import.ganz-om.invalid'
);

// 5) Mitarbeiter-Verdacht (CI5) — Import mit Sonstiges, „Rolle erzwingen“ AUS
$traps[] = $make(
    $blank, $iKd, $iLief, $iFirma, $iAnrede, $iKontakt, $iVor, $iNach, $iMail, $iStrasse, $iOrt, $iPlz, $iLand, $iRolle,
    '', '', '', 'fallen.mitarbeiter@demo-import.ganz-om.invalid', 'mitarbeiter', 'Mara', 'Fallen-MA'
);
$traps[count($traps) - 1][$iFirma] = '';
$traps[count($traps) - 1][$iAnrede] = 'Frau';
$traps[count($traps) - 1][$iKontakt] = 'Mara Fallen-MA';

// Bestehende Zeile „Abele GmbH“ mit nur LiefNr: LiefNr auf fremdes Format drehen (zusätzlicher Remap)
$patched = 0;
foreach ($rows as &$r) {
    if ($patched >= 1) {
        break;
    }
    $firma = trim((string) ($r[$iFirma] ?? ''));
    $kd = trim((string) ($r[$iKd] ?? ''));
    $lief = trim((string) ($r[$iLief] ?? ''));
    if ($firma === 'Abele GmbH' && $kd === '' && $lief === '70381') {
        $r[$iLief] = 'SUP-70381';
        $patched++;
    }
}
unset($r);

$outRows = array_merge($traps, $rows);

$out = fopen($dst, 'wb');
if ($out === false) {
    fwrite(STDERR, "Kann Ziel nicht schreiben: {$dst}\n");
    exit(1);
}
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $header, ';', '"', '\\');
foreach ($outRows as $r) {
    fputcsv($out, $r, ';', '"', '\\');
}
fclose($out);

echo 'OK: ' . count($traps) . ' Fallen-Zeilen + ' . count($rows) . ' Original = ' . count($outRows) . " Datenzeilen\n";
echo "Ziel: {$dst}\n";
echo "Hinweise:\n";
echo "- Import: Quellsystem Lexware oder Anderes Programm\n";
echo "- Standard-Rolle/Modus: Sonstiges\n";
echo "- Rolle erzwingen: AUS (sonst kein MA-Verdacht)\n";
echo "- Kalender-Haken: optional AN (nur bei bestätigtem MA)\n";
exit(0);
