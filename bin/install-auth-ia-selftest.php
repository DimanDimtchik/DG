<?php
declare(strict_types=1);

/**
 * IA — Install-Auth Offline-Selftest (Gate, State, Copy, Autoload, CLI vorhanden).
 *
 *   php bin/install-auth-ia-selftest.php
 *
 * @see docs/INSTALL-AUTH-REST-PLAN.md
 */

$root = dirname(__DIR__);
$fail = 0;

function ia_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require_once $root . '/src/autoload.php';

ia_ok(class_exists('InstallWizardState'), 'InstallWizardState');
ia_ok(class_exists('InstallOwnerBootstrap'), 'InstallOwnerBootstrap');
ia_ok(class_exists('InstallAuthGate'), 'InstallAuthGate');
ia_ok(is_readable($root . '/bin/install-owner-invite.php'), 'CLI install-owner-invite.php');

$installSrc = (string) file_get_contents($root . '/bin/install.php');
ia_ok(str_contains($installSrc, 'InstallAuthGate'), 'install.php nutzt AuthGate');
ia_ok(str_contains($installSrc, 'InstallWizardState'), 'install.php nutzt WizardState');
ia_ok(str_contains($installSrc, 'requiresAuthGate'), 'install.php Gate-Bedingung');
ia_ok(str_contains($installSrc, 'Abbruch hinterlässt keine kaputte'), 'install.php Abort-Hinweis');
ia_ok(!preg_match('/\b(?:IA\d+|NP\d+|IM\d+)\b/', $installSrc), 'keine Plan-Codes in install.php');

$indexSrc = (string) file_get_contents($root . '/index.php');
ia_ok(str_contains($indexSrc, 'InstallAuthGate::postAuthRedirect'), 'Login/Aktivierung Redirect');
ia_ok(str_contains($indexSrc, 'AuthService::loginUser($activateUser)'), 'Aktivierung Auto-Login');

$gexSrc = (string) file_get_contents($root . '/src/Kdv/KdvGexProvisionService.php');
ia_ok(str_contains($gexSrc, 'maybeBootstrapOwnerInvite'), 'GEX Apply: Owner-Invite Hook');
ia_ok(str_contains($gexSrc, 'install-owner-invite.php'), 'GEX Apply: CLI Subprozess');

$copySrc = (string) file_get_contents($root . '/src/Kdv/KdvNeukundeCopy.php');
ia_ok(str_contains($copySrc, 'labelActivateCta'), 'NeukundeCopy Aktivierungs-CTA');
ia_ok(str_contains($copySrc, 'activate_url'), 'NeukundeCopy activate_url');

// Wizard-State Roundtrip (Temp-Storage)
$probeInst = sys_get_temp_dir() . '/dg-ia-inst-' . getmypid();
@mkdir($probeInst . '/storage', 0755, true);
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', $probeInst);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', $probeInst . '/storage');
}
if (!function_exists('dg_storage_path')) {
    function dg_storage_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_STORAGE : DG_STORAGE . '/' . $rel;
    }
}

InstallWizardState::save([
    'current_step' => 3,
    'company' => ['name' => 'Probe Firma'],
    'db' => ['kas_pass' => 'secret', 'db_pass' => 'x'],
]);
$loaded = InstallWizardState::load();
ia_ok(($loaded['current_step'] ?? 0) === 3, 'WizardState speichert current_step');
ia_ok(($loaded['company']['name'] ?? '') === 'Probe Firma', 'WizardState company');
ia_ok(!isset($loaded['db']['kas_pass']), 'WizardState strippt kas_pass');

$merged = InstallWizardState::mergeWithSession(['current_step' => 4]);
ia_ok(($merged['current_step'] ?? 0) === 4, 'merge: Session gewinnt');
ia_ok(($merged['company']['name'] ?? '') === 'Probe Firma', 'merge: Disk füllt company');

InstallWizardState::clear();
ia_ok(InstallWizardState::load() === [], 'WizardState clear');

ia_ok(
    InstallAuthGate::sanitizeContinue('/install.php') === '/install.php',
    'sanitizeContinue erlaubt install'
);
ia_ok(
    InstallAuthGate::sanitizeContinue('https://evil.example/') === null,
    'sanitizeContinue blockt Open-Redirect'
);
ia_ok(
    InstallAuthGate::loginUrlWithContinue() === '/login?continue=%2Finstall.php',
    'loginUrlWithContinue'
);

if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
$appLocalDir = DG_INSTANCE_ROOT . '/config';
@mkdir($appLocalDir, 0755, true);
$appLocalFile = $appLocalDir . '/app.local.php';
file_put_contents(
    $appLocalFile,
    "<?php\ndeclare(strict_types=1);\nreturn ['session_name' => 'probe_other_session'];\n"
);
require_once $root . '/src/App.php';
$loginSession = trim((string) App::config('session_name', 'dg_crm_session'));
ia_ok($loginSession !== '', 'Login-Session-Name vorhanden');
ia_ok(
    InstallAuthGate::resolveSessionName() === $loginSession,
    'Installer nutzt denselben Session-Namen wie Login'
);
ia_ok(
    InstallAuthGate::resolveSessionName() !== 'probe_other_session',
    'abweichender app.local-Session-Name trennt Installer nicht vom Login'
);
@unlink($appLocalFile);
@rmdir($appLocalDir);

$html = KdvNeukundeCopy::mailHtml([
    'company' => 'Test',
    'install_url' => 'https://x.test/install.php',
    'activate_url' => 'https://x.test/konto-aktivieren?token=abc',
    'install_ready' => true,
]);
ia_ok(str_contains($html, 'Passwort festlegen'), 'Mail CTA Passwort');
ia_ok(str_contains($html, 'konto-aktivieren?token=abc'), 'Mail Aktivierungs-Link');
ia_ok(!str_contains(strtolower(strip_tags($html)), 'ia1'), 'Mail ohne Plan-Code');

// Aufräumen
@unlink($probeInst . '/storage/install-wizard-state.json');
@rmdir($probeInst . '/storage');
@rmdir($probeInst);

echo $fail === 0 ? "\nALLE TESTS OK\n" : "\n{$fail} FEHLER\n";
exit($fail === 0 ? 0 : 1);
