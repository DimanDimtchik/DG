<?php
declare(strict_types=1);

/**
 * HP1 — Formularmail trägt die hochgeladenen Dateien als Anhänge.
 *
 * Usage: php bin/hausmeister-probe-hp1-selftest.php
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
 * @param list<array<string, mixed>> $files
 */
function hp1_message(array $payload, array $files): MailMessage
{
    $method = new ReflectionMethod(WebsiteFormSubmitHandler::class, 'notificationMessage');
    $method->setAccessible(true);
    $message = $method->invoke(
        null,
        ['title' => 'Kontakt'],
        [
            'recipient_email' => 'buero@example.test',
            'mail_subject' => 'Formularanfrage',
        ],
        $payload,
        $files,
        'kunde@example.test',
        17
    );
    if (!$message instanceof MailMessage) {
        fwrite(STDERR, "FEHLER: Formularmail nicht gebaut\n");
        exit(1);
    }

    return $message;
}

function hp1_mime_attachment(string $mime, string $filename): string
{
    $parts = preg_split('/\r\n--dg_mix_/', $mime) ?: [];
    foreach ($parts as $part) {
        if (!str_contains($part, 'filename="' . $filename . '"')) {
            continue;
        }
        if (!str_contains($part, 'Content-Disposition: attachment')) {
            continue;
        }
        $split = preg_split("/\r\n\r\n/", $part, 2);
        if (!is_array($split) || count($split) < 2) {
            continue;
        }
        $body = preg_replace('/\r\n--.*$/s', '', $split[1]) ?? $split[1];
        $decoded = base64_decode(preg_replace('/\s+/', '', $body) ?? '', true);
        if (is_string($decoded)) {
            return $decoded;
        }
    }

    return '';
}

function hp1_remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            hp1_remove_tree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$handler = (string) file_get_contents($root . '/src/Website/WebsiteFormSubmitHandler.php');

ok(preg_match('/\|\s*HP0\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP0 abgehakt');
ok(preg_match('/\|\s*HP1\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP1 ab');
ok(str_contains($todos, '**HP1 ✅**'), 'TODOS nennt HP1 als erledigt');
ok(str_contains($todos, 'HP2'), 'TODOS zeigt als Nächstes HP2');
ok(str_contains($handler, 'attachments:'), 'Formularmail übergibt Anhänge an die Nachricht');
ok(str_contains($handler, 'MailMessage::attachmentFromFile'), 'Formularmail liest die gespeicherte Datei');
ok(str_contains($handler, 'WebsiteFormFileStorage::absolutePath'), 'Formularmail nimmt den gespeicherten Pfad');

$payload = [
    'name' => ['label' => 'Name', 'type' => 'text', 'value' => 'Alex Beispiel'],
    'email' => ['label' => 'E-Mail', 'type' => 'email', 'value' => 'kunde@example.test'],
    'nachricht' => ['label' => 'Nachricht', 'type' => 'textarea', 'value' => 'Bitte den Baum prüfen.'],
];

$without = hp1_message($payload, []);
ok($without->attachments === [], 'Mail ohne Datei hat keinen Anhang');
ok(str_contains($without->htmlBody, 'Alex Beispiel'), 'Mail ohne Datei behält den Namen');
ok(str_contains($without->htmlBody, 'Bitte den Baum prüfen.'), 'Mail ohne Datei behält die Nachricht');
ok(!str_contains($without->htmlBody, 'Dateien'), 'Mail ohne Datei bleibt ohne Dateizeile');
$withoutMime = $without->toMime('noreply@example.test', 'CRM', 'kunde@example.test', 'hp1-ohne@example.test');
ok(!str_contains($withoutMime, 'Content-Disposition: attachment'), 'Mail ohne Datei hat keine Anhang-Disposition');

$relDir = 'hp1-selftest/1';
$absDir = WebsiteFormFileStorage::baseDir() . '/' . $relDir;
if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
    fwrite(STDERR, "FEHLER: Testordner fehlt\n");
    exit(1);
}
$bytes = "HP1-ANHANG-INHALT\nBaumfoto";
$stored = 'aabbccddeeff0011.jpg';
$absFile = $absDir . '/' . $stored;
if (file_put_contents($absFile, $bytes) === false) {
    hp1_remove_tree(WebsiteFormFileStorage::baseDir() . '/hp1-selftest');
    fwrite(STDERR, "FEHLER: Testdatei nicht geschrieben\n");
    exit(1);
}

try {
    $withFile = hp1_message($payload, [
        [
            'field' => 'foto',
            'original_name' => 'baum.jpg',
            'stored_name' => $stored,
            'mime' => 'image/jpeg',
            'size' => strlen($bytes),
            'path' => $relDir . '/' . $stored,
        ],
    ]);
    ok(count($withFile->attachments) === 1, 'Mail mit einer Datei hat genau einen Anhang');
    ok(($withFile->attachments[0]['filename'] ?? '') === 'baum.jpg', 'Anhang trägt den Originalnamen');
    ok(($withFile->attachments[0]['content'] ?? '') === $bytes, 'Anhang trägt den Dateiinhalt');
    ok(($withFile->attachments[0]['mime'] ?? '') === 'image/jpeg', 'Anhang trägt den Dateityp');
    ok(str_contains($withFile->htmlBody, 'Alex Beispiel'), 'Mail mit Datei behält den Namen');
    ok(str_contains($withFile->htmlBody, 'Bitte den Baum prüfen.'), 'Mail mit Datei behält die Nachricht');
    $withMime = $withFile->toMime('noreply@example.test', 'CRM', 'kunde@example.test', 'hp1-mit@example.test');
    ok(str_contains($withMime, 'Content-Type: multipart/mixed'), 'Mail mit Datei ist multipart/mixed');
    ok(str_contains($withMime, 'Content-Disposition: attachment'), 'Mail mit Datei setzt die Anhang-Disposition');
    ok(str_contains($withMime, 'filename="baum.jpg"'), 'Mail mit Datei nennt den Dateinamen');
    ok(hp1_mime_attachment($withMime, 'baum.jpg') === $bytes, 'Mail-Anhang lässt sich mit dem Dateiinhalt lesen');

    $filenameOnlyFailed = false;
    try {
        $filenameOnly = hp1_message($payload, [
            [
                'field' => 'foto',
                'original_name' => 'baum.jpg',
            ],
        ]);
        ok($filenameOnly->attachments === [], 'Dateiname allein erzeugt keinen Anhang');
        $filenameMime = $filenameOnly->toMime('noreply@example.test', 'CRM', null, 'hp1-name@example.test');
        ok(!str_contains($filenameMime, 'Content-Disposition: attachment'), 'Dateiname allein setzt keine Anhang-Disposition');
        ok(hp1_mime_attachment($filenameMime, 'baum.jpg') === '', 'Dateiname allein liefert keinen Dateiinhalt');
    } catch (RuntimeException $e) {
        $filenameOnlyFailed = true;
        ok($e->getMessage() !== '', 'Dateiname allein gilt nicht als Anhang');
    }
    ok($filenameOnlyFailed, 'Dateiname allein wird nicht als Anhang verschickt');
} finally {
    hp1_remove_tree(WebsiteFormFileStorage::baseDir() . '/hp1-selftest');
}

echo "hausmeister-probe-hp1-selftest: OK\n";
exit(0);
