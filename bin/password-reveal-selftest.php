<?php
declare(strict_types=1);

/**
 * Guard: Passwort-Auge global im CRM-Head, Login ohne zweites Skript, PIN bleibt ohne Auto-Auge.
 *
 * Usage: php bin/password-reveal-selftest.php
 */
$root = dirname(__DIR__);

function assertReveal(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$head = (string) file_get_contents($root . '/views/partials/head.php');
$login = (string) file_get_contents($root . '/views/login.php');
$js = (string) file_get_contents($root . '/assets/js/password-reveal.js');
$css = (string) file_get_contents($root . '/assets/css/dg.css');
$register = (string) file_get_contents($root . '/views/register.php');

assertReveal(str_contains($head, "/assets/js/password-reveal.js"), 'Head lädt password-reveal.js');
assertReveal(!str_contains($login, 'password-reveal.js'), 'Login lädt das Skript nicht doppelt');
assertReveal(str_contains($login, 'dg-password-field'), 'Login behält das Auge-Markup');
assertReveal(str_contains($js, 'isPinField'), 'JS lässt PIN-Felder aus');
assertReveal(str_contains($js, 'data-password-reveal'), 'JS merkt umschlossene Felder');
assertReveal(str_contains($js, 'input[type="password"]'), 'JS findet Passwortfelder');
assertReveal(str_contains($css, '.dg-password-field input'), 'CSS für Passwort-Feld');
assertReveal(str_contains($css, 'padding-right: 2.85rem'), 'Platz für das Auge');
assertReveal(str_contains($register, 'type="password"'), 'Registrierung hat Passwortfelder');

echo "Password-Reveal Selftest bestanden.\n";
