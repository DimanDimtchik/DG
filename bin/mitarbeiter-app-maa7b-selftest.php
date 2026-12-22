<?php
declare(strict_types=1);

/**
 * MAA7b — Android-Kamera der Mitarbeiter-App für den Fotonachweis.
 * Kein Standort.
 *
 * Usage: php bin/mitarbeiter-app-maa7b-selftest.php
 */

function assertMaa7b(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$privacy = (string) file_get_contents($root . '/docs/MOBILE-APPS-PRIVACY.md');
$manifestPath = $root . '/apps/mitarbeiter/android/app/src/main/AndroidManifest.xml';
$debugPath = $root . '/apps/mitarbeiter/android/app/src/debug/AndroidManifest.xml';
$profilePath = $root . '/apps/mitarbeiter/android/app/src/profile/AndroidManifest.xml';
$kalenderPath = $root . '/apps/kalender/android/app/src/main/AndroidManifest.xml';
$jobsPath = $root . '/apps/mitarbeiter/lib/jobs_tab.dart';

assertMaa7b(is_file($manifestPath), 'Android-Manifest der Mitarbeiter-App ist vorhanden');
assertMaa7b(preg_match('/\|\s*MAA7b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA7b ab');
assertMaa7b(preg_match('/\|\s*MAA8\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt den Closeout ab');
assertMaa7b(str_contains($plan, 'Serie **MAA0–MAA8 ✅**'), 'Plan nennt die Serie als abgeschlossen');

$manifest = (string) file_get_contents($manifestPath);
assertMaa7b(str_contains($manifest, 'android.permission.CAMERA'), 'Manifest enthält die Kamera-Freigabe');
assertMaa7b(str_contains($manifest, 'android.permission.INTERNET'), 'Manifest behält die Netzfreigabe');
assertMaa7b(str_contains($manifest, 'android.media.action.IMAGE_CAPTURE'), 'Manifest kann die Kamera-App für den Fotonachweis finden');
assertMaa7b(str_contains($manifest, 'android.hardware.camera') && str_contains($manifest, 'android:required="false"'), 'Kamera-Hardware ist nicht Pflicht');
assertMaa7b(!str_contains($manifest, 'ACCESS_FINE_LOCATION'), 'ACCESS_FINE_LOCATION fehlt weiter');
assertMaa7b(!str_contains($manifest, 'ACCESS_COARSE_LOCATION'), 'kein grober Standort');
assertMaa7b(!str_contains($manifest, 'ACCESS_BACKGROUND_LOCATION'), 'kein Standort im Hintergrund');
assertMaa7b(!str_contains($manifest, 'android.permission.RECORD_AUDIO'), 'kein Mikrofon');
assertMaa7b(!str_contains($manifest, 'READ_MEDIA_IMAGES'), 'keine breite Fotomediathek');
assertMaa7b(!str_contains($manifest, 'READ_EXTERNAL_STORAGE'), 'kein allgemeiner Speicherzugriff');
assertMaa7b(!preg_match('/\bMAA[0-9]/', $manifest), 'Manifest ohne Plan-Code');
assertMaa7b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $manifest), 'Manifest ohne Tenant-Hardcode');

foreach ([$debugPath, $profilePath] as $sidePath) {
    assertMaa7b(is_file($sidePath), basename(dirname($sidePath)) . '-Manifest ist vorhanden');
    $side = (string) file_get_contents($sidePath);
    assertMaa7b(!str_contains($side, 'ACCESS_FINE_LOCATION'), basename(dirname($sidePath)) . ': kein Standort');
    assertMaa7b(!str_contains($side, 'android.permission.CAMERA'), basename(dirname($sidePath)) . ': Kamera bleibt im Hauptmanifest');
}

assertMaa7b(is_file($kalenderPath), 'Android-Manifest der Kalender-App ist vorhanden');
$kalender = (string) file_get_contents($kalenderPath);
assertMaa7b(!str_contains($kalender, 'android.permission.CAMERA'), 'Kalender-App bleibt ohne Kamera-Freigabe');
assertMaa7b(!str_contains($kalender, 'ACCESS_FINE_LOCATION'), 'Kalender-App bleibt ohne Standort');

$jobs = (string) file_get_contents($jobsPath);
assertMaa7b(str_contains($jobs, 'ImageSource.camera'), 'Fotonachweis öffnet die Kamera');
assertMaa7b(str_contains($jobs, 'JobPhotoSource.camera'), 'Kamera startet erst nach der Wahl');

assertMaa7b(str_contains($privacy, 'Fotonachweis'), 'Datenschutz-Doc nennt den Fotonachweis');
assertMaa7b(str_contains($privacy, 'Nutzeraktion') || str_contains($privacy, 'Tipp'), 'Datenschutz-Doc nennt die Nutzeraktion');
assertMaa7b(str_contains($privacy, 'CAMERA'), 'Datenschutz-Doc nennt die Android-Kamera-Freigabe');
assertMaa7b(str_contains($privacy, 'ACCESS_FINE_LOCATION'), 'Datenschutz-Doc behält die Absage zum genauen Standort');
assertMaa7b(str_contains($privacy, 'Standort'), 'Datenschutz-Doc behält den Standort-Hinweis');
assertMaa7b(str_contains($privacy, 'Nein'), 'Datenschutz-Doc behält die Absage zum Standort');
assertMaa7b(!preg_match('/kontur-cosmetics|iqstrom|info@ganz-om/i', $privacy), 'Datenschutz-Doc ohne Tenant-Hardcode');

echo "MAA7b Selftest bestanden.\n";
