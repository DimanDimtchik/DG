<?php
declare(strict_types=1);

/**
 * MAA7a — iOS-Projekt der Mitarbeiter-App, Kamera-Hinweis, Datenschutz.
 * Kein Zertifikat, kein Upload, keine Secrets.
 *
 * Usage: php bin/mitarbeiter-app-maa7a-selftest.php
 */

function assertMaa7a(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$ios = $root . '/apps/mitarbeiter/ios';
$plistPath = $ios . '/Runner/Info.plist';
$pbxPath = $ios . '/Runner.xcodeproj/project.pbxproj';
$deStrings = $ios . '/Runner/de.lproj/InfoPlist.strings';
$enStrings = $ios . '/Runner/en.lproj/InfoPlist.strings';
$store = (string) file_get_contents($root . '/apps/mitarbeiter/STORE-PREP.md');
$privacy = (string) file_get_contents($root . '/docs/MOBILE-APPS-PRIVACY.md');

assertMaa7a(is_dir($ios), 'iOS-Ordner der Mitarbeiter-App ist vorhanden');
assertMaa7a(is_file($plistPath), 'iOS-Info ist vorhanden');
assertMaa7a(is_file($pbxPath), 'Xcode-Projekt ist vorhanden');
assertMaa7a(is_file($ios . '/Runner/AppDelegate.swift'), 'iOS-AppDelegate ist vorhanden');
assertMaa7a(!is_dir($root . '/apps/kalender/ios'), 'Kalender-App bleibt ohne iOS-Ordner');
assertMaa7a(preg_match('/\|\s*MAA7a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA7a ab');
assertMaa7a(str_contains($plan, 'Nächste Mini-ID: **MAA7b**'), 'Plan nennt MAA7b als nächsten Schritt');

$plist = (string) file_get_contents($plistPath);
$pbx = (string) file_get_contents($pbxPath);
assertMaa7a(str_contains($pbx, 'PRODUCT_BUNDLE_IDENTIFIER = de.dgcrm.mitarbeiter;'), 'Bundle-ID der App ist gesetzt');
assertMaa7a(substr_count($pbx, 'PRODUCT_BUNDLE_IDENTIFIER = de.dgcrm.mitarbeiter;') >= 3, 'Bundle-ID gilt für die App-Konfigurationen');
assertMaa7a(!str_contains($pbx, 'de.ganzsoft.dgMitarbeiter'), 'alte aus dem Android-Namen abgeleitete Bundle-ID fehlt');
assertMaa7a(!preg_match('/DEVELOPMENT_TEAM\s*=\s*[A-Z0-9]+;/', $pbx), 'kein Development-Team im Projekt');
assertMaa7a(str_contains($plist, '<string>DG Mitarbeiter</string>'), 'Anzeigename ist DG Mitarbeiter');
assertMaa7a(str_contains($plist, 'NSCameraUsageDescription'), 'Kamera-Hinweis ist in der iOS-Info');
assertMaa7a(str_contains($plist, 'NSPhotoLibraryUsageDescription'), 'Fotohinweis ist in der iOS-Info');
assertMaa7a(str_contains($plist, 'Fotonachweis am eigenen Auftrag'), 'Hinweis nennt den Fotonachweis am eigenen Auftrag');
assertMaa7a(!str_contains($plist, 'NSLocation'), 'iOS-Info enthält keinen Standort-Hinweis');
assertMaa7a(!str_contains($plist, 'NSMicrophoneUsageDescription'), 'iOS-Info enthält keinen Mikrofon-Hinweis');
assertMaa7a(!preg_match('/\bMAA[0-9]/', $plist), 'iOS-Info ohne Plan-Code');
assertMaa7a(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $plist), 'iOS-Info ohne Tenant-Hardcode');

assertMaa7a(is_file($deStrings) && is_file($enStrings), 'deutsche und englische Info-Texte sind vorhanden');
$de = (string) file_get_contents($deStrings);
$en = (string) file_get_contents($enStrings);
assertMaa7a(str_contains($de, 'NSCameraUsageDescription') && str_contains($de, 'Fotonachweis'), 'deutscher Kamerahinweis nennt den Fotonachweis');
assertMaa7a(str_contains($de, 'NSPhotoLibraryUsageDescription'), 'deutscher Fotohinweis ist vorhanden');
assertMaa7a(str_contains($en, 'NSCameraUsageDescription') && str_contains($en, 'photo proof'), 'englischer Kamerahinweis nennt den Fotonachweis');
assertMaa7a(str_contains($en, 'NSPhotoLibraryUsageDescription'), 'englischer Fotohinweis ist vorhanden');
assertMaa7a(str_contains($pbx, 'de.lproj/InfoPlist.strings') && str_contains($pbx, 'en.lproj/InfoPlist.strings'), 'Xcode-Projekt bindet beide Info-Texte ein');

$secretHits = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ios, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $name = $file->getFilename();
    if (preg_match('/\.(p12|mobileprovision|cer|pem|jks|keystore)$/i', $name) === 1) {
        $secretHits[] = $name;
    }
}
assertMaa7a($secretHits === [], 'kein Zertifikat und kein Profil im iOS-Ordner');

assertMaa7a(str_contains($store, 'de.dgcrm.mitarbeiter'), 'Store-Prep nennt die iOS-Bundle-ID');
assertMaa7a(str_contains($store, 'vorhanden'), 'Store-Prep nennt das vorhandene iOS-Projekt');
assertMaa7a(str_contains($store, 'Fotonachweis'), 'Store-Prep nennt den Kamerahinweis für den Fotonachweis');
assertMaa7a(!str_contains($store, 'Ordner `ios/` fehlt'), 'Store-Prep sagt nicht mehr, dass der iOS-Ordner fehlt');

assertMaa7a(str_contains($privacy, 'Fotonachweis'), 'Datenschutz-Doc nennt den Fotonachweis');
assertMaa7a(str_contains($privacy, 'Nutzeraktion') || str_contains($privacy, 'diesen Tipp'), 'Datenschutz-Doc nennt die Nutzeraktion');
assertMaa7a(str_contains($privacy, 'de.dgcrm.mitarbeiter'), 'Datenschutz-Doc nennt die iOS-Bundle-ID');
assertMaa7a(str_contains($privacy, 'Standort'), 'Datenschutz-Doc behält den Standort-Hinweis');
assertMaa7a(str_contains($privacy, 'Nein'), 'Datenschutz-Doc behält die Absage zum Standort');
assertMaa7a(!preg_match('/kontur-cosmetics|iqstrom|info@ganz-om/i', $privacy), 'Datenschutz-Doc ohne Tenant-Hardcode');

echo "MAA7a Selftest bestanden.\n";
