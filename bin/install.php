<?php
declare(strict_types=1);

/**
 * Multi-step installation wizard.
 * Access via browser: https://example.com/install.php
 * After successful installation the script locks itself.
 *
 * Shared Core (SI2): Locals/Storage/Lock nur unter DG_INSTANCE_ROOT — nie shared/config.
 * Boot-Reihenfolge wie bootstrap.php (Stub/nginx/Env, sonst Full-Tree-Fallback).
 */

define('DG_ROOT', dirname(__DIR__));

if (!defined('DG_INSTANCE_ROOT')) {
    $fromServer = isset($_SERVER['DG_INSTANCE_ROOT']) ? trim((string) $_SERVER['DG_INSTANCE_ROOT']) : '';
    $fromEnv = getenv('DG_INSTANCE_ROOT');
    $fromEnv = is_string($fromEnv) ? trim($fromEnv) : '';
    $candidate = $fromServer !== '' ? $fromServer : $fromEnv;

    if ($candidate !== '') {
        define('DG_INSTANCE_ROOT', rtrim(str_replace('\\', '/', $candidate), '/'));
    } elseif (
        is_readable(DG_ROOT . '/config/database.local.php')
        || is_readable(DG_ROOT . '/config/users.php')
        || is_dir(DG_ROOT . '/storage')
    ) {
        // Klassisches Full-Tree (All-Inkl): Codebaum = Instanz.
        define('DG_INSTANCE_ROOT', DG_ROOT);
    } else {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "DG_INSTANCE_ROOT fehlt. Shared-Core-Installer braucht Stub/nginx/Env oder Full-Tree-Locals.\n";
        exit(1);
    }
}

if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', DG_INSTANCE_ROOT . '/storage');
}

if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}

if (!function_exists('dg_storage_path')) {
    function dg_storage_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_STORAGE : DG_STORAGE . '/' . $rel;
    }
}

require_once DG_ROOT . '/src/autoload.php';

if (class_exists('UiLocale')) {
    UiLocale::boot();
}

// Session-Name wie Login/App::boot — sonst sieht /install.php die Anmeldung nicht.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(InstallAuthGate::resolveSessionName());
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

InstallAuthGate::bootConfigOnly();

// ── API (Import-Fortschritt, Vorlagen) ──────────────────────────

$apiAction = (string) ($_GET['action'] ?? '');
if ($apiAction !== '') {
    if ($apiAction === 'import-template') {
        if (InstallOwnerBootstrap::requiresAuthGate() && InstallAuthGate::currentAdmin() === null) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => PublicUiText::message('Anmeldung erforderlich.')]);
            exit;
        }
        $type = (string) ($_GET['type'] ?? '');
        $csv = InstallImportQueue::templateDownload($type);
        if ($csv === null) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => PublicUiText::message('Vorlage nicht verfügbar.')]);
            exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="import-vorlage-' . $type . '.csv"');
        echo $csv;
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    if (InstallOwnerBootstrap::requiresAuthGate() && InstallAuthGate::currentAdmin() === null) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => PublicUiText::message('Anmeldung erforderlich.')]);
        exit;
    }
    $wizardSession = $_SESSION['install_wizard'] ?? [];
    if (empty($wizardSession['install_ready'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => PublicUiText::message('Installation nicht bereit.')]);
        exit;
    }

    if ($apiAction === 'import-run') {
        $result = InstallImportRunner::processNext();
        $state = $result['state'] ?? [];
        echo json_encode([
            'ok' => (bool) ($result['ok'] ?? false),
            'done' => (bool) ($result['done'] ?? false),
            'progress' => InstallImportQueue::overallProgress($state),
            'state' => $state,
            'message' => $result['message'] ?? '',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($apiAction === 'import-finish') {
        InstallImportRunner::finalizeInstallation($wizardSession);
        $_SESSION['install_wizard']['done'] = true;
        $_SESSION['install_wizard']['import_running'] = false;
        echo json_encode(['ok' => true]);
        exit;
    }

    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => PublicUiText::message('Unbekannte Aktion.')]);
    exit;
}

$lockFile = DG_STORAGE . '/.installed';
if (is_file($lockFile)) {
    http_response_code(403);
    $lang = htmlspecialchars(UiLocale::htmlLang(), ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><title>' . htmlspecialchars(PublicUiText::shown('Gesperrt'), ENT_QUOTES, 'UTF-8') . '</title></head>';
    echo '<body style="font-family:sans-serif;padding:3rem;text-align:center">';
    echo '<h1>' . htmlspecialchars(PublicUiText::shown('Installation bereits abgeschlossen'), ENT_QUOTES, 'UTF-8') . '</h1>';
    echo '<p>' . htmlspecialchars(PublicUiText::shown('Diese Seite ist gesperrt.'), ENT_QUOTES, 'UTF-8') . ' <a href="/login">' . htmlspecialchars(PublicUiText::shown('Zum Login'), ENT_QUOTES, 'UTF-8') . '</a></p></body></html>';
    exit;
}

// Auth-Gate: GEX/vorbereitete Hülle oder vorhandener Owner — kein öffentlicher Wizard
if (InstallOwnerBootstrap::requiresAuthGate()) {
    $installAdmin = InstallAuthGate::currentAdmin();
    if ($installAdmin === null) {
        $gateReason = InstallOwnerBootstrap::hasOwnerUser()
            ? 'Für die Einrichtung ist eine Anmeldung erforderlich. Nutzen Sie den Link aus Ihrer Einladungs-E-Mail, um ein Passwort zu vergeben.'
            : 'Die Einladung für Ihren Zugang wird vorbereitet bzw. wurde per E-Mail versendet. Ohne Anmeldung ist die Installationsseite gesperrt.';
        http_response_code(401);
        header('Content-Type: text/html; charset=UTF-8');
        echo InstallAuthGate::renderGateHtml($gateReason);
        exit;
    }
}

// Vorausfüllung aus Shop/KDV (storage/install-prefill.json)
$installPrefillFile = DG_STORAGE . '/install-prefill.json';
$installPrefillRaw = [];
if (is_readable($installPrefillFile)) {
    $prefillRaw = json_decode((string) file_get_contents($installPrefillFile), true);
    if (is_array($prefillRaw)) {
        $installPrefillRaw = $prefillRaw;
        $wizardPrefill = $_SESSION['install_wizard'] ?? [];
        if (!isset($wizardPrefill['company']) || !is_array($wizardPrefill['company'])) {
            $wizardPrefill['company'] = [];
        }
        if (!empty($prefillRaw['company_name']) && ($wizardPrefill['company']['name'] ?? '') === '') {
            $wizardPrefill['company']['name'] = trim((string) $prefillRaw['company_name']);
        }
        if (!empty($prefillRaw['contact_email']) && ($wizardPrefill['company']['email'] ?? '') === '') {
            $wizardPrefill['company']['email'] = trim((string) $prefillRaw['contact_email']);
        }
        if (!empty($prefillRaw['contact_phone']) && ($wizardPrefill['company']['phone'] ?? '') === '') {
            $wizardPrefill['company']['phone'] = trim((string) $prefillRaw['contact_phone']);
        }
        $kinds = $prefillRaw['business_kind'] ?? null;
        if (is_array($kinds) && empty($wizardPrefill['company']['business_kind'])) {
            $wizardPrefill['company']['business_kind'] = array_values(array_filter(array_map('strval', $kinds)));
        } elseif (!empty($prefillRaw['business_profile']) && empty($wizardPrefill['company']['business_kind'])) {
            require_once DG_ROOT . '/src/autoload.php';
            $wizardPrefill['company']['business_kind'] = WebsiteHomepageTemplates::businessKindsFromProfile(
                (string) $prefillRaw['business_profile']
            );
        }
        $prefillDomain = KdvKundeSubdomain::normalizeHostname((string) ($prefillRaw['domain'] ?? ''));
        if ($prefillDomain !== '' && empty($wizardPrefill['crm_host'])) {
            $wizardPrefill['crm_host'] = $prefillDomain;
            $wizardPrefill['crm_login_url'] = InstallKundeSubdomainWizard::loginUrlForHost($prefillDomain);
        }
        $_SESSION['install_wizard'] = $wizardPrefill;
    }
}

// Persistierter Stand (Abbruch/Resume) mit Session mergen
$_SESSION['install_wizard'] = InstallWizardState::mergeWithSession(
    is_array($_SESSION['install_wizard'] ?? null) ? $_SESSION['install_wizard'] : []
);

// Bootstrap-Owner als Vorschlag für Schritt 6
$ownerMarker = InstallOwnerBootstrap::readMarker();
if (is_array($ownerMarker) && !empty($ownerMarker['email'])) {
    $wizardPrefillUsers = $_SESSION['install_wizard'] ?? [];
    if (empty($wizardPrefillUsers['users']) || !is_array($wizardPrefillUsers['users'])) {
        $wizardPrefillUsers['users'] = [[
            'email' => (string) $ownerMarker['email'],
            'display_name' => (string) ($ownerMarker['display_name'] ?? ''),
            'role' => 'administrator',
            'bootstrapped' => true,
        ]];
        $_SESSION['install_wizard'] = $wizardPrefillUsers;
    }
}

// ── Wizard state ────────────────────────────────────────────────

$wizard = $_SESSION['install_wizard'] ?? [];
// GEX-Resume: DB-Zugangsdaten aus Local nachladen (State speichert kein Passwort)
$preparedDbResume = InstallDbHosting::preparedDatabase();
if ($preparedDbResume !== null) {
    if (!isset($wizard['db']) || !is_array($wizard['db'])) {
        $wizard['db'] = [];
    }
    if (($wizard['db']['db_name'] ?? '') === '' && ($wizard['db']['existing_db_name'] ?? '') === '') {
        $wizard['db']['use_existing'] = true;
        $wizard['db']['use_prepared_db'] = true;
        $wizard['db']['db_host'] = $preparedDbResume['host'] !== '' ? $preparedDbResume['host'] : 'localhost';
        $wizard['db']['db_name'] = $preparedDbResume['database'];
        $wizard['db']['db_user'] = $preparedDbResume['username'];
        $wizard['db']['db_pass'] = $preparedDbResume['password'];
        $wizard['db']['existing_db_name'] = $preparedDbResume['database'];
        $wizard['db']['existing_db_pass'] = $preparedDbResume['password'];
    } elseif (($wizard['db']['db_pass'] ?? '') === '' || ($wizard['db']['existing_db_pass'] ?? '') === '') {
        $wizard['db']['db_pass'] = $preparedDbResume['password'];
        $wizard['db']['existing_db_pass'] = $preparedDbResume['password'];
        if (($wizard['db']['db_name'] ?? '') === '') {
            $wizard['db']['db_name'] = $preparedDbResume['database'];
        }
        if (($wizard['db']['db_user'] ?? '') === '') {
            $wizard['db']['db_user'] = $preparedDbResume['username'];
        }
    }
    $_SESSION['install_wizard'] = $wizard;
}
$step = max(1, min(6, (int) ($_POST['step'] ?? $_GET['step'] ?? $wizard['current_step'] ?? 1)));
$errors = [];
$hints = [];

// ── Step processing ─────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedStep = (int) ($_POST['step'] ?? 1);

    if ($postedStep === 1) {
        $dbMode = installDbHostingMode();
        $kasCreds = $dbMode['allow_kas'] ? installKasCredentials() : null;
        $kasLogin = $dbMode['allow_kas']
            ? ($kasCreds['login'] ?? trim((string) ($_POST['kas_login'] ?? '')))
            : '';
        $kasPass = $dbMode['allow_kas']
            ? ($kasCreds['pass'] ?? (string) ($_POST['kas_pass'] ?? ''))
            : '';

        $wizard['db'] = [
            'kas_login' => $kasLogin,
            'kas_pass'  => $kasPass,
            'db_host'   => 'localhost',
            'db_name'   => '',
            'db_user'   => '',
            'db_pass'   => '',
        ];
        $smtpDefaults = InstallSmtpHosting::defaults(
            $kasLogin,
            InstallDbHosting::isSharedCore()
        );
        $wizard['smtp'] = InstallSmtpHosting::normalizeWizardInput($_POST, $smtpDefaults);

        // Shared Core (GEX): immer vorbereitete/bestehende DB — kein KAS-Create.
        $useExisting = $dbMode['require_existing_db']
            || ($_POST['use_existing_db'] ?? '') === '1'
            || ($dbMode['default_use_existing'] && !array_key_exists('use_existing_db', $_POST));
        $wizard['db']['use_existing'] = $useExisting;
        $wizard['db']['existing_db_name'] = trim($_POST['existing_db_name'] ?? '');
        $wizard['db']['existing_db_pass'] = trim($_POST['existing_db_pass'] ?? '');
        $preparedDb = InstallDbHosting::preparedDatabase();
        $usePreparedDb = $dbMode['require_existing_db']
            && $preparedDb !== null
            && (($_POST['use_prepared_db'] ?? '') === '1' || !array_key_exists('existing_db_name', $_POST));
        if ($usePreparedDb && $preparedDb !== null) {
            $wizard['db']['use_prepared_db'] = true;
            $wizard['db']['existing_db_name'] = $preparedDb['database'];
            $wizard['db']['existing_db_pass'] = $preparedDb['password'];
            $wizard['db']['db_host'] = $preparedDb['host'] !== '' ? $preparedDb['host'] : 'localhost';
        }

        $db = $wizard['db'];

        if ($dbMode['allow_kas']) {
            if ($db['kas_login'] === '') {
                $errors[] = $kasCreds === null
                    ? 'Hosting-Zugang fehlt (Betreiber: config/kas.local.php hinterlegen).'
                    : 'KAS-Login ist erforderlich.';
            }
            if ($db['kas_pass'] === '') {
                $errors[] = $kasCreds === null
                    ? 'Hosting-Zugang unvollständig (Betreiber: config/kas.local.php).'
                    : 'KAS-Passwort ist erforderlich.';
            }
        }

        if ($dbMode['require_existing_db'] || !empty($db['use_existing'])) {
            if (empty($wizard['db']['use_prepared_db'])) {
                if ($db['existing_db_name'] === '') {
                    $errors[] = 'Datenbankname ist erforderlich (vorbereitete oder bestehende Datenbank).';
                }
                if ($db['existing_db_pass'] === '') {
                    $errors[] = 'Datenbank-Passwort ist erforderlich.';
                }
            }
        }

        foreach (InstallSmtpHosting::validateWizard($wizard['smtp']) as $smtpError) {
            $errors[] = $smtpError;
        }

        if (empty($errors)) {
            if (!empty($db['use_existing']) || $dbMode['require_existing_db']) {
                // Bestehende/vorbereitete Datenbank (GEX-Soll und Full-Tree-Option)
                if (!empty($wizard['db']['use_prepared_db']) && $preparedDb !== null) {
                    $wizard['db']['db_name'] = $preparedDb['database'];
                    $wizard['db']['db_user'] = $preparedDb['username'];
                    $wizard['db']['db_pass'] = $preparedDb['password'];
                    $wizard['db']['db_host'] = $preparedDb['host'] !== '' ? $preparedDb['host'] : 'localhost';
                } else {
                    $wizard['db']['db_name'] = $db['existing_db_name'];
                    $wizard['db']['db_user'] = $db['existing_db_name'];
                    $wizard['db']['db_pass'] = $db['existing_db_pass'];
                }
                $wizard['db']['use_existing'] = true;
                $db = $wizard['db'];
            } elseif ($dbMode['allow_kas']) {
                // Legacy Full-Tree: neue DB über KAS-API
                $kasResult = kasCreateDatabase($db['kas_login'], $db['kas_pass']);
                if ($kasResult === null) {
                    $errors[] = 'KAS-API: Datenbank konnte nicht erstellt werden. Bitte prüfen Sie Ihre KAS-Zugangsdaten.';
                } else {
                    $wizard['db']['db_name'] = $kasResult['database'];
                    $wizard['db']['db_user'] = $kasResult['database'];
                    $wizard['db']['db_pass'] = $kasResult['password'];
                    $db = $wizard['db'];
                }
            } else {
                $errors[] = 'Datenbankangaben unvollständig.';
            }
        }

        if (empty($errors)) {
            try {
                $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $db['db_host'], $db['db_name']);
                $testPdo = new PDO($dsn, $db['db_user'], $db['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                // Check if tables already exist
                $existingTables = $testPdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($existingTables)) {
                    $wizard['db']['has_existing_tables'] = true;
                    $wizard['db']['table_count'] = count($existingTables);
                }
            } catch (Throwable $e) {
                $errors[] = 'DB-Verbindung fehlgeschlagen: ' . $e->getMessage();
            }
        }

        if (empty($errors)) {
            $step = 2;
        } else {
            $step = 1;
        }
    }

    if ($postedStep === 2) {
        $wizard['migration'] = [
            'has_domain'      => ($_POST['has_domain'] ?? '') === '1',
            'existing_domain' => trim($_POST['existing_domain'] ?? ''),
            'domain_transfer' => ($_POST['domain_transfer'] ?? '') === '1',
            'has_email'       => ($_POST['has_email'] ?? '') === '1',
            'email_migrate'   => ($_POST['email_migrate'] ?? '') === '1',
            'old_imap_host'   => trim($_POST['old_imap_host'] ?? ''),
            'old_imap_user'   => trim($_POST['old_imap_user'] ?? ''),
            'old_imap_pass'   => trim($_POST['old_imap_pass'] ?? ''),
            'email_addresses' => trim($_POST['email_addresses'] ?? ''),
            'auto_crm_confirm'=> ($_POST['auto_crm_confirm'] ?? '') === '1',
            'provider'        => '',
        ];

        $step2Errors = InstallKundeSubdomainWizard::validateStep($_POST);
        foreach ($step2Errors as $err) {
            $errors[] = $err;
        }

        $mig = $wizard['migration'];
        if (empty($errors) && $mig['has_domain'] && $mig['existing_domain'] !== '') {
            $wizard['migration']['provider'] = DomainMigrationService::detectProvider($mig['existing_domain']);
            $wizard['migration']['domain_resolves'] = DomainMigrationService::domainExists($mig['existing_domain']);
            $wizard['migration']['has_mx'] = DomainMigrationService::hasMxRecords($mig['existing_domain']);
        }

        if (empty($errors) && InstallKundeSubdomainWizard::wantsAutoCrm($mig)) {
            $crmHost = InstallKundeSubdomainWizard::resolveCrmHost(
                ['domain' => (string) ($wizard['crm_host'] ?? '')],
                $_SERVER
            );
            if ($crmHost !== '') {
                $wizard['crm_host'] = $crmHost;
                $wizard['crm_login_url'] = InstallKundeSubdomainWizard::loginUrlForHost($crmHost);
            }
            $wizard['migration']['auto_crm'] = true;
        } else {
            $wizard['migration']['auto_crm'] = false;
        }

        $step = empty($errors) ? 3 : 2;
    }

    if ($postedStep === 3) {
        $wizard['company'] = [
            'name'          => trim($_POST['company_name'] ?? ''),
            'legal_name'    => trim($_POST['legal_name'] ?? ''),
            'company_type'  => trim($_POST['company_type'] ?? ''),
            'business_kind' => $_POST['business_kind'] ?? [],
            'industry'      => trim($_POST['industry'] ?? ''),
            'email'         => trim($_POST['company_email'] ?? ''),
            'phone'         => trim($_POST['company_phone'] ?? ''),
            'street'        => trim($_POST['street'] ?? ''),
            'postal'        => trim($_POST['postal'] ?? ''),
            'city'          => trim($_POST['city'] ?? ''),
            'country'       => trim($_POST['country'] ?? 'DE') ?: 'DE',
        ];

        $c = $wizard['company'];
        if ($c['name'] === '') { $errors[] = 'Firmenname ist erforderlich.'; }
        if ($c['company_type'] === '') { $errors[] = 'Rechtsform ist erforderlich.'; }
        if (empty($c['business_kind'])) { $errors[] = 'Bitte wählen Sie mindestens eine Geschäftsart.'; }
        if ($c['email'] === '' || !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) { $errors[] = 'Gültige Firmen-E-Mail ist erforderlich.'; }
        if ($c['street'] === '' || $c['postal'] === '' || $c['city'] === '') { $errors[] = 'Vollständige Adresse ist erforderlich.'; }

        $step = empty($errors) ? 4 : 3;
    }

    if ($postedStep === 4) {
        $wizard['legal'] = [
            'owners' => [],
            'tax_number'     => trim($_POST['tax_number'] ?? ''),
            'vat_id'         => trim($_POST['vat_id'] ?? ''),
            'tax_id'         => trim($_POST['tax_id'] ?? ''),
            'register_court' => trim($_POST['register_court'] ?? ''),
            'register_number'=> trim($_POST['register_number'] ?? ''),
            'authority_name' => trim($_POST['authority_name'] ?? ''),
            'authority_url'  => trim($_POST['authority_url'] ?? ''),
            'chamber_name'   => trim($_POST['chamber_name'] ?? ''),
            'job_title'      => trim($_POST['job_title'] ?? ''),
            'job_title_country' => trim($_POST['job_title_country'] ?? 'Deutschland'),
        ];

        $ownerNames = $_POST['owner_name'] ?? [];
        $ownerRoles = $_POST['owner_role'] ?? [];
        foreach ($ownerNames as $i => $name) {
            $name = trim($name);
            $role = trim($ownerRoles[$i] ?? '');
            if ($name !== '') {
                $wizard['legal']['owners'][] = ['name' => $name, 'role' => $role];
            }
        }

        if (empty($wizard['legal']['owners'])) {
            $errors[] = 'Mindestens ein Inhaber/Geschäftsführer ist erforderlich.';
        }

        $l = $wizard['legal'];
        if ($l['tax_number'] === '') {
            $hints[] = ['field' => 'Steuernummer', 'text' => 'Beantragen Sie diese beim Finanzamt Ihres Betriebssitzes. Die Steuernummer wird automatisch bei der Gewerbeanmeldung oder Anmeldung beim Finanzamt (Fragebogen zur steuerlichen Erfassung) vergeben.'];
        }
        if ($l['vat_id'] === '') {
            $hints[] = ['field' => 'USt-IdNr.', 'text' => 'Beantragen Sie diese beim Bundeszentralamt für Steuern: <a href="https://www.bzst.de" target="_blank">www.bzst.de</a>. Pflicht bei innergemeinschaftlichem Handel.'];
        }
        if ($l['tax_id'] === '') {
            $hints[] = ['field' => 'Steuer-ID (Steuerliche Identifikationsnummer)', 'text' => 'Die 11-stellige Steuer-ID erhalten Sie automatisch vom BZSt. Falls nicht vorhanden: <a href="https://www.bzst.de/DE/Privatpersonen/SteuerlicheIdentifikationsnummer/steuerlicheidentifikationsnummer_node.html" target="_blank">Hier erneut anfordern</a>.'];
        }

        $companyType = $wizard['company']['company_type'] ?? '';
        $needsRegister = in_array($companyType, ['gmbh', 'gmbh_igr', 'gmbh_co_kg', 'ug', 'ug_igr', 'ag', 'kg', 'ohg', 'ek', 'eg', 'ggmbh'], true);
        if ($needsRegister && $l['register_number'] === '') {
            $hints[] = ['field' => 'Handelsregister', 'text' => 'Für ' . ($companyType === 'ev' ? 'Vereinsregister' : 'Handelsregister') . '-pflichtige Rechtsformen: Eintragung erfolgt über das zuständige Amtsgericht.'];
        }

        $needsAuthority = in_array($companyType, ['praxis', 'kanzlei'], true);
        if ($needsAuthority && $l['authority_name'] === '') {
            $hints[] = ['field' => 'Aufsichtsbehörde', 'text' => 'Pflicht für zulassungspflichtige Berufe. Geben Sie die zuständige Kammer oder Aufsichtsbehörde an (z.B. Ärztekammer, Rechtsanwaltskammer).'];
        }

        $step = empty($errors) ? 5 : 4;
        $wizard['hints'] = $hints;
    }

    if ($postedStep === 5) {
        $wizard['import'] = ['enabled' => []];
        $skipImport = isset($_POST['import_skip']) || (($_POST['import_skip'] ?? '') === '1');
        if (!$skipImport) {
            foreach (array_keys(InstallImportQueue::TYPES) as $importType) {
                if (($_POST['import_' . $importType] ?? '') === '1') {
                    $wizard['import']['enabled'][$importType] = true;
                }
            }
        }

        if (!$skipImport && !empty($wizard['import']['enabled'])) {
            try {
                $sources = [];
                foreach (array_keys($wizard['import']['enabled']) as $importType) {
                    $sources[$importType] = InstallImportSourcePresets::normalize(
                        (string) ($_POST['import_source'][$importType] ?? 'other')
                    );
                }
                $wizard['import']['sources'] = $sources;
                $jobs = InstallImportQueue::buildJobsFromUploads(
                    $wizard['import']['enabled'],
                    $_FILES,
                    $sources,
                    ['website_url' => trim((string) ($_POST['website_start_url'] ?? ''))]
                );
                InstallImportQueue::saveManifest($jobs);
                InstallImportQueue::saveState([
                    'jobs' => $jobs,
                    'current_index' => 0,
                    'phase' => 'pending',
                ]);
                $wizard['import']['job_count'] = count($jobs);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        } else {
            $wizard['import']['skipped'] = true;
        }

        $step = empty($errors) ? 6 : 5;
    }

    if ($postedStep === 6) {
        $wizard['users'] = [];
        $userEmails = $_POST['user_email'] ?? [];
        $userNames  = $_POST['user_display_name'] ?? [];
        $userRoles  = $_POST['user_role'] ?? [];

        foreach ($userEmails as $i => $email) {
            $email = trim($email);
            $displayName = trim($userNames[$i] ?? '');
            $role = trim($userRoles[$i] ?? 'administrator');
            if ($email !== '') {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Ungültige E-Mail: $email";
                } else {
                    $wizard['users'][] = [
                        'email'        => $email,
                        'display_name' => $displayName,
                        'role'         => $role,
                    ];
                }
            }
        }

        if (empty($wizard['users'])) {
            $errors[] = 'Mindestens ein Benutzer ist erforderlich.';
        }

        if (empty($errors)) {
            $hasImport = !empty($wizard['import']['job_count']);
            $result = performInstallation($wizard, deferLock: $hasImport);
            if ($result['success']) {
                $wizard['install_ready'] = true;
                if ($hasImport) {
                    $wizard['import_running'] = true;
                } else {
                    $wizard['done'] = true;
                }
                $wizard['invited'] = $result['invited'];
            } else {
                $errors[] = $result['error'];
            }
        }

        if (!empty($errors)) {
            $step = 6;
        }
    }

    $wizard['current_step'] = $step;
    $_SESSION['install_wizard'] = $wizard;
    try {
        InstallWizardState::save($wizard);
    } catch (Throwable $stateErr) {
        $errors[] = 'Zwischenstand konnte nicht gespeichert werden: ' . $stateErr->getMessage();
    }
}

// ── Installation logic ──────────────────────────────────────────

function performInstallation(array $wizard, bool $deferLock = false): array
{
    try {
        $db = $wizard['db'];
        $company = $wizard['company'];
        $legal = $wizard['legal'];
        $users = $wizard['users'];

        // Locals + Storage nur unter Instanz-Hülle (SI2) — nie DG_ROOT/config bei Shared Core.
        $configDir = dg_instance_path('config');
        if (DG_INSTANCE_ROOT !== DG_ROOT) {
            $sharedConfig = rtrim(str_replace('\\', '/', DG_ROOT . '/config'), '/');
            $instanceConfig = rtrim(str_replace('\\', '/', $configDir), '/');
            if ($instanceConfig === $sharedConfig || str_starts_with($instanceConfig . '/', $sharedConfig . '/')) {
                throw new RuntimeException(
                    'Installer darf Locals nicht nach shared/config schreiben (DG_INSTANCE_ROOT prüfen).'
                );
            }
        }
        if (!is_dir($configDir)) {
            mkdir($configDir, 0755, true);
        }

        // database.local.php (volle Keys wie DatabaseSettings / GEX-Provision)
        KdvGexMariaDbProvision::writeDatabaseLocal(
            $configDir . '/database.local.php',
            (string) $db['db_name'],
            (string) ($db['db_user'] !== '' ? $db['db_user'] : $db['db_name']),
            (string) $db['db_pass'],
            (string) ($db['db_host'] ?? 'localhost')
        );

        // app.local.php
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $baseUrl = ($https ? 'https' : 'http') . '://' . $host;
        $sessionName = preg_replace('/[^a-z0-9_]/', '_', strtolower($company['name'])) . '_session';

        file_put_contents($configDir . '/app.local.php', sprintf(
            "<?php\ndeclare(strict_types=1);\n\nreturn [\n    'name' => %s,\n    'crm_name' => %s,\n    'home_url' => %s,\n    'session_name' => %s,\n];\n",
            var_export($company['name'], true),
            var_export($company['name'], true),
            var_export($baseUrl, true),
            var_export($sessionName, true)
        ));

        // Storage + tmp-upload unter Instanz (DG_STORAGE / DG_INSTANCE_ROOT)
        $storageDirs = ['logs', 'media', 'contacts', 'vouchers',
                        'mail/sent', 'mail/inbox', 'install-import'];
        if (!is_dir(DG_STORAGE)) {
            mkdir(DG_STORAGE, 0755, true);
        }
        foreach ($storageDirs as $d) {
            $path = dg_storage_path($d);
            if (!is_dir($path)) {
                mkdir($path, 0755, true);
            }
        }
        $tmpUpload = dg_instance_path('tmp-upload');
        if (!is_dir($tmpUpload)) {
            mkdir($tmpUpload, 0755, true);
        }
        file_put_contents(DG_STORAGE . '/.htaccess', "Deny from all\n");

        // Boot the app for migrations and settings
        require_once DG_ROOT . '/src/autoload.php';
        require_once DG_ROOT . '/src/App.php';
        App::reloadConfig();
        MigrationRunner::runPending();
        // Standard-Abteilungen inkl. Modulrechte (Migration 024 greift ggf. vor Seed)
        DepartmentRepository::ensureMissingDefaults();

        // Save company settings
        CompanySettings::save([
            'name'       => $company['name'],
            'email'      => $company['email'],
            'phone'      => $company['phone'],
            'website'    => $baseUrl,
            'street'     => $company['street'],
            'postal'     => $company['postal'],
            'city'       => $company['city'],
            'country'    => $company['country'],
            'tax_number' => $legal['tax_number'],
            'vat_id'     => $legal['vat_id'],
        ]);

        // Benutzer: Bootstrap-Owner wiederverwenden; weitere neu einladen
        $invited = [];
        $usersConfig = [];
        $pdo = Database::pdo();
        $roleMap = [
            'administrator'       => ['administrator'],
            'dg_eigenmitarbeiter' => ['dg_eigenmitarbeiter'],
        ];
        $insertUser = $pdo->prepare(
            'INSERT INTO dg_users (username, password_hash, email, display_name, role, employee_active)
             VALUES (:username, :password_hash, :email, :display_name, :role, 1)'
        );

        foreach ($users as $u) {
            $email = strtolower(trim((string) $u['email']));
            if ($email === '') {
                continue;
            }
            $displayName = (string) ($u['display_name'] ?: explode('@', $email)[0]);
            $roles = $roleMap[$u['role']] ?? ['administrator'];
            $role = (string) ($roles[0] ?? 'administrator');

            $existingUser = UserRepository::findByEmail($email);
            if ($existingUser !== null) {
                $hashStmt = $pdo->prepare('SELECT password_hash FROM dg_users WHERE id = :id LIMIT 1');
                $hashStmt->execute(['id' => $existingUser->id]);
                $existingHash = (string) ($hashStmt->fetchColumn() ?: '');
                $usersConfig[$existingUser->id] = [
                    'id' => $existingUser->id,
                    'username' => $existingUser->username,
                    'display_name' => $existingUser->displayName !== '' ? $existingUser->displayName : $displayName,
                    'email' => $existingUser->email,
                    'password_hash' => $existingHash,
                    'roles' => $roles,
                    'employee_active' => true,
                ];
                // Keine zweite Einladung an den bereits aktivierten Bootstrap-Owner
                continue;
            }

            $usernameBase = strtolower((string) (explode('@', $email)[0] ?? 'user'));
            $usernameBase = preg_replace('/[^a-z0-9._-]/', '', $usernameBase) ?: 'user';
            $username = $usernameBase;
            $n = 0;
            while (UserRepository::usernameExists($username)) {
                ++$n;
                $username = $usernameBase . $n;
                if ($n > 50) {
                    $username = $usernameBase . '-' . bin2hex(random_bytes(2));
                    break;
                }
            }

            // Zufallshash — Passwort setzt der Nutzer über den Einladungslink
            $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

            $insertUser->execute([
                'username' => $username,
                'password_hash' => $passwordHash,
                'email' => $email,
                'display_name' => $displayName,
                'role' => $role,
            ]);
            $userId = (int) $pdo->lastInsertId();
            if ($userId < 1) {
                throw new RuntimeException('Benutzer konnte nicht angelegt werden: ' . $email);
            }

            $token = PasswordResetService::issueInviteToken($userId, 604800);

            $usersConfig[$userId] = [
                'id'              => $userId,
                'username'        => $username,
                'display_name'    => $displayName,
                'email'           => $email,
                'password_hash'   => $passwordHash,
                'roles'           => $roles,
                'employee_active' => true,
            ];

            $invited[] = [
                'email' => $email,
                'name'  => $displayName,
                'token' => $token,
                'role'  => $u['role'],
            ];
        }

        if ($usersConfig === []) {
            throw new RuntimeException('Mindestens ein Administrator ist erforderlich.');
        }

        // Write users.php
        $usersPhp = "<?php\ndeclare(strict_types=1);\n\nreturn [\n    'department_members' => [],\n    'users' => [\n";
        foreach ($usersConfig as $id => $u) {
            $usersPhp .= "        $id => [\n";
            $usersPhp .= "            'id' => $id,\n";
            $usersPhp .= "            'username' => " . var_export($u['username'], true) . ",\n";
            $usersPhp .= "            'display_name' => " . var_export($u['display_name'], true) . ",\n";
            $usersPhp .= "            'email' => " . var_export($u['email'], true) . ",\n";
            $usersPhp .= "            'password_hash' => " . var_export($u['password_hash'], true) . ",\n";
            $usersPhp .= "            'roles' => " . var_export($u['roles'], true) . ",\n";
            $usersPhp .= "            'employee_active' => " . ($u['employee_active'] ? 'true' : 'false') . ",\n";
            $usersPhp .= "        ],\n";
        }
        $usersPhp .= "    ],\n];\n";
        file_put_contents($configDir . '/users.php', $usersPhp);
        App::reloadConfig();

        // Kontakte für Benutzer + Inhaber (ohne CRM-Login, sofern nur Inhaber)
        $seedUsers = [];
        foreach ($usersConfig as $id => $u) {
            $seedUsers[] = [
                'id' => (int) $id,
                'email' => (string) $u['email'],
                'display_name' => (string) $u['display_name'],
                'role' => (string) (($u['roles'][0] ?? 'administrator')),
            ];
        }
        $seedResult = InstallPersonContactSeeder::seed(
            is_array($legal['owners'] ?? null) ? $legal['owners'] : [],
            $seedUsers,
            $company
        );

        // Save extended settings (Inhaber inkl. optionaler CRM-Benutzer-Verknüpfung)
        $extendedData = [
            'legal_name'    => $company['legal_name'],
            'company_type'  => $company['company_type'],
            'industry'      => $company['industry'],
            'tax_numbers'   => [
                'est'            => $legal['tax_number'],
                'ust'            => $legal['vat_id'],
                'steuer_id'      => $legal['tax_id'],
                'gst' => '', 'kst' => '', 'wirtschafts_id' => '',
            ],
            'trade_register' => [
                'court'  => $legal['register_court'],
                'number' => $legal['register_number'],
            ],
            'owners' => $seedResult['owners'],
        ];

        if (!empty($legal['authority_name'])) {
            $extendedData['professional_chambers'] = [[
                'name'      => $legal['authority_name'],
                'member_no' => '',
                'contact'   => '',
                'phone'     => '',
                'email'     => '',
            ]];
        }

        SettingsStore::set(CompanyExtendedSettings::STORE_KEY, $extendedData);

        // Save business kind for AGB/Impressum generator
        SettingsStore::set('install_business_kind', $company['business_kind']);

        // Pflichtseiten, Startseite, Kontaktformular, Menü, Wartungsmodus
        try {
            WebsiteBootstrapService::bootstrap(1, [
                'overwrite' => false,
                'enable_maintenance' => true,
            ]);
        } catch (Throwable $bootstrapError) {
            $existingHints = SettingsStore::get('install_hints', []);
            if (!is_array($existingHints)) {
                $existingHints = [];
            }
            $existingHints[] = [
                'field' => 'Website',
                'text' => 'Pflichtseiten konnten nicht automatisch angelegt werden: '
                    . htmlspecialchars($bootstrapError->getMessage(), ENT_QUOTES, 'UTF-8'),
            ];
            SettingsStore::set('install_hints', $existingHints);
        }

        // SMTP hosting-neutral: Host aus Wizard (kein hartes *.kasserver.com auf GEX)
        $smtpPayload = InstallSmtpHosting::mailSettingsPayload(
            is_array($wizard['smtp'] ?? null) ? $wizard['smtp'] : []
        );
        if ($smtpPayload !== null) {
            MailSettings::save($smtpPayload);
        }

        // Send invitation emails
        foreach ($invited as $inv) {
            sendInvitationEmail($inv['email'], $inv['name'], $inv['token'], $company['name'], $baseUrl);
        }

        // Save hints (Website-Hinweise nicht überschreiben)
        $hints = is_array($wizard['hints'] ?? null) ? $wizard['hints'] : [];
        if (($seedResult['created'] ?? 0) > 0 || ($seedResult['linked'] ?? 0) > 0) {
            $hints[] = [
                'field' => 'Kontakte',
                'text' => sprintf(
                    'Aus der Installation: %d Kontakt(e) angelegt, %d mit CRM-Benutzer verknüpft. '
                    . 'CRM-Backend-Login nur für eingeladene Benutzer — weitere Zugänge (App/PIN) später im Kontakt.',
                    (int) ($seedResult['created'] ?? 0),
                    (int) ($seedResult['linked'] ?? 0)
                ),
            ];
        }
        foreach ($seedResult['errors'] ?? [] as $seedErr) {
            $hints[] = [
                'field' => 'Kontakte',
                'text' => htmlspecialchars((string) $seedErr, ENT_QUOTES, 'UTF-8'),
            ];
        }
        $existingHints = SettingsStore::get('install_hints', []);
        if (is_array($existingHints) && $existingHints !== []) {
            $hints = array_merge($existingHints, $hints);
        }
        if ($hints !== []) {
            SettingsStore::set('install_hints', $hints);
        }

        // Lock installer (nach Datenimport, falls vorhanden)
        if (!$deferLock) {
            InstallImportRunner::finalizeInstallation($wizard);
            try {
                InstallWizardState::clear();
            } catch (Throwable) {
            }
        }

        return ['success' => true, 'invited' => $invited];

    } catch (Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function sendInvitationEmail(string $email, string $name, string $token, string $companyName, string $baseUrl): void
{
    $activateUrl = $baseUrl . '/konto-aktivieren?token=' . rawurlencode($token);
    $subject = "Ihr Zugang zu $companyName";

    $html = '<div style="font-family:system-ui,sans-serif;max-width:500px;margin:0 auto;padding:2rem">'
        . '<h2 style="color:#1e293b">Willkommen bei ' . htmlspecialchars($companyName) . '</h2>'
        . '<p>Hallo ' . htmlspecialchars($name) . ',</p>'
        . '<p>Ihr Benutzerkonto wurde angelegt. Bitte bestätigen Sie Ihre E-Mail-Adresse und vergeben Sie ein Passwort:</p>'
        . '<p style="margin:24px 0"><a href="' . htmlspecialchars($activateUrl) . '" '
        . 'style="display:inline-block;padding:12px 24px;background:#2563eb;color:#fff;text-decoration:none;border-radius:6px;font-weight:600">'
        . 'E-Mail bestätigen &amp; Passwort vergeben</a></p>'
        . '<p style="font-size:13px;color:#64748b">Dieser Link ist 7 Tage gültig.</p>'
        . '</div>';

    $text = "Willkommen bei $companyName\n\n"
        . "Hallo $name,\n\n"
        . "Ihr Benutzerkonto wurde angelegt. Bestätigen Sie Ihre E-Mail und vergeben Sie ein Passwort:\n"
        . "$activateUrl\n\n"
        . "Der Link ist 7 Tage gültig.\n";

    $headers = "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";

    @mail($email, $subject, $html, $headers);
}

// ── KAS API ─────────────────────────────────────────────────────

function kasCreateDatabase(string $kasLogin, string $kasPassword): ?array
{
    $dbPassword = bin2hex(random_bytes(12));
    $params = json_encode([
        'kas_login'        => $kasLogin,
        'kas_auth_type'    => 'plain',
        'kas_auth_data'    => $kasPassword,
        'kas_action'       => 'add_database',
        'KasRequestParams' => ['database_password' => $dbPassword],
    ]);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => "Content-Type: application/json\r\n",
        'content' => $params, 'timeout' => 30,
    ]]);
    $response = @file_get_contents('https://kasapi.kasserver.com/json-api', false, $ctx);
    if ($response === false) { return null; }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['Response']['ReturnInfo'])) { return null; }
    return ['database' => $data['Response']['ReturnInfo'], 'password' => $dbPassword];
}

// ── System checks ───────────────────────────────────────────────

function systemChecks(): array
{
    $checks = [];
    // Mindest PHP 8.5 (Sicherheitsstand); Label zeigt die laufende Version, damit keine Verwechslung mit 8.1 entsteht.
    $phpOk = version_compare(PHP_VERSION, '8.5.0', '>=');
    $checks['PHP ' . PHP_VERSION . ' (mindestens 8.5)'] = $phpOk;
    $checks['PDO MySQL']  = extension_loaded('pdo_mysql');
    $checks['mbstring']   = extension_loaded('mbstring');
    $checks['json']       = extension_loaded('json');
    $checks['ZipArchive'] = class_exists('ZipArchive');
    // Shared Core (SI3): Beschreibbarkeit nur der Instanz-Pfade — nie DG_ROOT/config / shared/config.
    $instanceConfig = dg_instance_path('config');
    $checks['config/ beschreibbar'] = is_writable($instanceConfig)
        || (!is_dir($instanceConfig) && is_writable(DG_INSTANCE_ROOT));
    $checks['storage/ beschreibbar'] = is_writable(DG_STORAGE)
        || (!is_dir(DG_STORAGE) && is_writable(DG_INSTANCE_ROOT));
    $checks['mail() verfügbar'] = function_exists('mail');
    return $checks;
}

/**
 * Shared Core (GEX): Code unter DG_ROOT, Locals/Storage unter DG_INSTANCE_ROOT.
 */
function installIsSharedCore(): bool
{
    return InstallDbHosting::isSharedCore();
}

/**
 * Datenbank-Schritt: GEX = vorbereitete DB ohne KAS; Full-Tree = Legacy-KAS möglich.
 *
 * @return array{allow_kas: bool, require_existing_db: bool, default_use_existing: bool}
 */
function installDbHostingMode(): array
{
    return InstallDbHosting::mode();
}

/**
 * Betreiber-KAS aus config/kas.local.php (Kunden sehen KAS nicht; Hosting wird vom Anbieter verwaltet).
 * Nur Full-Tree/Legacy — Shared Core nutzt keinen KAS-Pfad.
 *
 * @return array{login: string, pass: string}|null
 */
function installKasCredentials(): ?array
{
    $candidates = [
        DG_ROOT . '/config/kas.local.php',
        dirname(DG_ROOT) . '/config/kas.local.php',
    ];
    foreach ($candidates as $path) {
        if (!is_file($path)) {
            continue;
        }
        $cfg = @include $path;
        if (!is_array($cfg)) {
            continue;
        }
        $login = trim((string) ($cfg['kas_login'] ?? ''));
        $pass = (string) ($cfg['kas_auth_data'] ?? $cfg['kas_pass'] ?? '');
        if ($login !== '' && $pass !== '') {
            return ['login' => $login, 'pass' => $pass];
        }
    }

    return null;
}

$installDbMode = installDbHostingMode();
$installSharedCore = installIsSharedCore();
$kasManaged = $installDbMode['allow_kas'] ? installKasCredentials() : null;
$kasHidden = $kasManaged !== null;
$showKasUi = $installDbMode['allow_kas'] && !$kasHidden;
$preparedDbUi = $installSharedCore ? InstallDbHosting::preparedDatabase() : null;
$dbUseExistingDefault = $installDbMode['default_use_existing']
    || !empty($wizard['db']['use_existing']);
$smtpKasHint = $showKasUi
    ? trim((string) ($wizard['db']['kas_login'] ?? ''))
    : trim((string) ($kasManaged['login'] ?? ($wizard['db']['kas_login'] ?? '')));
$smtpDefaults = InstallSmtpHosting::defaults($smtpKasHint !== '' ? $smtpKasHint : null, $installSharedCore);
$smtpWizard = is_array($wizard['smtp'] ?? null) ? $wizard['smtp'] : [];
$smtpLaterChecked = array_key_exists('later', $smtpWizard)
    ? !empty($smtpWizard['later'])
    : !empty($smtpDefaults['default_later']);
$smtpHostValue = (string) ($smtpWizard['host'] ?? $smtpDefaults['smtp_host']);
$smtpPortValue = (int) ($smtpWizard['port'] ?? $smtpDefaults['smtp_port']);
$smtpEncValue = (string) ($smtpWizard['encryption'] ?? $smtpDefaults['smtp_encryption']);
$smtpEmailValue = (string) ($smtpWizard['email'] ?? '');
$smtpPasswordValue = (string) ($smtpWizard['password'] ?? '');

$checks = systemChecks();
$allPassed = !in_array(false, $checks, true);

// ── Business kind options ───────────────────────────────────────

$businessKinds = [
    'products'    => 'Warenverkauf / Online-Shop',
    'services'    => 'Dienstleistungen',
    'both'        => 'Waren und Dienstleistungen',
    'association' => 'Verein / gemeinnützige Organisation',
    'law'         => 'Kanzlei (Rechtsanwalt, Steuerberater, Notar)',
    'medical'     => 'Praxis (Arzt, Therapeut, Heilpraktiker)',
    'consulting'  => 'Beratung / Coaching',
    'crafts'      => 'Handwerk',
    'gastro'      => 'Gastronomie / Hotel',
    'it'          => 'IT / Software / Agentur',
];

// ── Company types ───────────────────────────────────────────────

$companyTypes = [
    'einzelunternehmen' => 'Einzelunternehmen',
    'freiberufler' => 'Freiberufler',
    'gbr' => 'GbR',
    'ohg' => 'OHG',
    'kg' => 'KG',
    'gmbh' => 'GmbH',
    'gmbh_igr' => 'GmbH i. Gr.',
    'gmbh_co_kg' => 'GmbH & Co. KG',
    'ug' => 'UG (haftungsbeschränkt)',
    'ug_igr' => 'UG i. Gr.',
    'ag' => 'Aktiengesellschaft (AG)',
    'ek' => 'Eingetragener Kaufmann (e.K.)',
    'ev' => 'eingetragener Verein (e.V.)',
    'ggmbh' => 'gemeinnützige GmbH (gGmbH)',
    'stiftung' => 'Stiftung',
    'partg' => 'Partnerschaftsgesellschaft (PartG)',
    'praxis' => 'Praxis',
    'kanzlei' => 'Kanzlei',
    'koerperschaft' => 'Körperschaft des öffentlichen Rechts',
    'gewerbetreibender' => 'Gewerbetreibender',
];

// ── User role options ───────────────────────────────────────────

$userRoles = [
    'administrator'       => 'Geschäftsführer / Inhaber (voller Zugriff)',
    'dg_eigenmitarbeiter' => 'Mitarbeiter (Buchhalter, IT, Personal)',
];

// ── Render ───────────────────────────────────────────────────────

$done = !empty($wizard['done']);
$importRunning = !empty($wizard['import_running']);
$version = is_readable(DG_ROOT . '/config/version.php') ? (string) require DG_ROOT . '/config/version.php' : '?';
$importState = InstallImportQueue::loadState();
$importJobs = is_array($importState) ? ($importState['jobs'] ?? []) : [];

$installCrmHost = InstallKundeSubdomainWizard::resolveCrmHost(
    ['domain' => (string) ($wizard['crm_host'] ?? ($installPrefillRaw['domain'] ?? ''))],
    $_SERVER
);
$installCrmTexts = InstallKundeSubdomainWizard::textsForHost($installCrmHost);
if ($installCrmTexts['login_url'] !== '' && empty($wizard['crm_login_url'])) {
    $wizard['crm_login_url'] = $installCrmTexts['login_url'];
}
if ($installCrmTexts['host'] !== '' && empty($wizard['crm_host'])) {
    $wizard['crm_host'] = $installCrmTexts['host'];
}
$installSuccessLoginUrl = trim((string) ($wizard['crm_login_url'] ?? $installCrmTexts['login_url'] ?? ''));
$installSuccessHost = trim((string) ($wizard['crm_host'] ?? $installCrmTexts['host'] ?? ''));
$installSuccessShowCrm = $installSuccessHost !== '' && (
    !empty($wizard['migration']['auto_crm'])
    || InstallKundeSubdomainWizard::isAutoCrmHost($installSuccessHost)
);

?><!doctype html>
<html lang="<?= View::escape(UiLocale::htmlLang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= View::escape(PublicUiText::shown('CRM Installation') . ($done ? '' : (' – ' . UiLocale::tf('crm.public.step_of', ['step' => (string) $step], 'Schritt ' . $step . ' von 6')))) ?></title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,-apple-system,sans-serif;background:#f4f5f7;color:#1e293b;line-height:1.6}
.wrap{max-width:640px;margin:2rem auto;padding:0 1rem}
.card{background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);padding:2rem;margin-bottom:1.5rem}
h1{font-size:1.5rem;margin-bottom:.25rem}
h2{font-size:1.1rem;margin:1.5rem 0 .75rem;color:#475569;border-bottom:1px solid #e2e8f0;padding-bottom:.4rem}
h2:first-child{margin-top:0}
label{display:block;font-size:.875rem;font-weight:600;margin-bottom:.25rem;color:#334155}
input[type=text],input[type=email],input[type=password],input[type=tel],input[type=file],select{
  width:100%;padding:.5rem .75rem;border:1px solid #cbd5e1;border-radius:6px;font-size:.9rem;margin-bottom:.75rem}
input:focus,select:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.15)}
.hint{font-size:.8rem;color:#64748b;margin-top:-.5rem;margin-bottom:.75rem}
.btn{display:inline-block;padding:.6rem 1.5rem;background:#2563eb;color:#fff;border:none;border-radius:6px;font-size:.95rem;cursor:pointer;font-weight:600;text-decoration:none}
.btn:hover{background:#1d4ed8}
.btn-secondary{background:#64748b}.btn-secondary:hover{background:#475569}
.btn-link{background:none;color:#2563eb;padding:0;font-size:.85rem;font-weight:600}
.btn:disabled{opacity:.5;cursor:not-allowed}
.check{display:flex;align-items:center;gap:.5rem;padding:.3rem 0;font-size:.9rem}
.check .ok{color:#16a34a}
.check .fail{color:#dc2626}
.errors{background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:1rem;margin-bottom:1rem}
.errors li{color:#dc2626;font-size:.9rem;margin-left:1rem}
.success{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:1.5rem;text-align:center}
.success h2{color:#16a34a;border:none;margin:0 0 .5rem}
.hint-box{background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:1rem;margin-bottom:1rem}
.hint-box h3{font-size:.9rem;color:#92400e;margin-bottom:.5rem}
.hint-box p{font-size:.85rem;color:#78350f;margin-bottom:.5rem}
.hint-box a{color:#2563eb}
.steps{display:flex;gap:0;margin-bottom:1.5rem;overflow-x:auto}
.step-indicator{flex:1;text-align:center;padding:.5rem .25rem;font-size:.72rem;font-weight:600;color:#94a3b8;border-bottom:3px solid #e2e8f0;white-space:nowrap}
.step-indicator.active{color:#2563eb;border-bottom-color:#2563eb}
.step-indicator.done{color:#16a34a;border-bottom-color:#16a34a}
.checkbox-group{display:grid;grid-template-columns:1fr;gap:.25rem .75rem;margin-bottom:.75rem}
.checkbox-group label{display:flex;align-items:flex-start;gap:.4rem;font-weight:400;font-size:.875rem;cursor:pointer}
.import-block{border:1px solid #e2e8f0;border-radius:8px;padding:1rem;margin-bottom:1rem;background:#f8fafc}
.import-block.is-disabled{opacity:.55}
.import-block__head{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem}
.import-block__source{margin-top:.75rem}
.import-source-hint{font-size:.8rem;color:#475569;background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:.65rem .75rem;margin:.5rem 0 0}
.import-source-hint strong{color:#334155}
.owner-row,.user-row{display:grid;grid-template-columns:1fr 1fr auto;gap:.5rem;align-items:start;margin-bottom:.5rem}
.user-row{grid-template-columns:1fr 1fr 1fr auto}
.remove-btn{background:none;border:none;color:#dc2626;cursor:pointer;font-size:1.2rem;padding:.5rem;line-height:1}
.add-btn{background:none;border:none;color:#2563eb;cursor:pointer;font-size:.9rem;font-weight:600;padding:.25rem 0}
.add-btn:hover{text-decoration:underline}
.nav-buttons{display:flex;gap:1rem;margin-top:1.5rem}
.dg-install-sync{margin:1rem 0;padding:1rem 1.1rem;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc}
.dg-install-sync__bar{height:8px;border-radius:999px;background:#e2e8f0;overflow:hidden;margin-bottom:1rem}
.dg-install-sync__bar-fill{display:block;height:100%;background:linear-gradient(90deg,#3b82f6,#2563eb);border-radius:999px;transition:width .35s ease}
.dg-install-sync.is-error .dg-install-sync__bar-fill{background:#dc2626}
.dg-install-sync__steps{list-style:none;display:grid;gap:.45rem;margin:0 0 .75rem;padding:0}
.dg-install-sync__step{font-size:.85rem;color:#64748b;display:flex;align-items:center;gap:.5rem}
.dg-install-sync__step::before{content:'';width:.55rem;height:.55rem;border-radius:50%;background:#cbd5e1;flex-shrink:0}
.dg-install-sync__step.is-active{color:#1e40af;font-weight:600}
.dg-install-sync__step.is-active::before{background:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.2)}
.dg-install-sync__step.is-done{color:#166534}
.dg-install-sync__step.is-done::before{background:#16a34a}
.dg-install-sync__step.is-error{color:#b91c1c}
.dg-install-sync__step.is-error::before{background:#dc2626}
.dg-install-sync__status{font-size:.9rem;color:#334155;margin:0}
.dg-install-sync__error{font-size:.85rem;color:#b91c1c;margin:.5rem 0 0}
</style>
</head>
<body>
<div class="wrap">

<div class="card" style="padding:1.25rem 2rem">
<h1><?= PublicUiText::e('CRM Installation') ?></h1>
<p style="color:#64748b;font-size:.85rem">Version <?= htmlspecialchars($version) ?></p>
<?php if (!$done && !$importRunning): ?>
<p style="color:#64748b;font-size:.85rem;margin-top:.5rem"><?= PublicUiText::e('Sie können jederzeit abbrechen und später nach der Anmeldung weitermachen. Ein Abbruch hinterlässt keine kaputte Installation — Ihr Zwischenstand wird gespeichert.') ?></p>
<?php endif; ?>
</div>

<?php if (!$done && !$importRunning): ?>
<div class="steps">
    <div class="step-indicator <?= $step === 1 ? 'active' : ($step > 1 ? 'done' : '') ?>"><?= PublicUiText::e('1. DB') ?></div>
    <div class="step-indicator <?= $step === 2 ? 'active' : ($step > 2 ? 'done' : '') ?>"><?= PublicUiText::e('2. Domain') ?></div>
    <div class="step-indicator <?= $step === 3 ? 'active' : ($step > 3 ? 'done' : '') ?>"><?= PublicUiText::e('3. Firma') ?></div>
    <div class="step-indicator <?= $step === 4 ? 'active' : ($step > 4 ? 'done' : '') ?>"><?= PublicUiText::e('4. Recht') ?></div>
    <div class="step-indicator <?= $step === 5 ? 'active' : ($step > 5 ? 'done' : '') ?>"><?= PublicUiText::e('5. Import') ?></div>
    <div class="step-indicator <?= $step === 6 ? 'active' : '' ?>"><?= PublicUiText::e('6. Benutzer') ?></div>
</div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="errors"><ul>
<?php foreach ($errors as $e): ?><li><?= htmlspecialchars(PublicUiText::message((string) $e)) ?></li><?php endforeach; ?>
</ul></div>
<?php endif; ?>

<?php if ($importRunning): ?>
<div class="card" data-install-import-root data-install-import="1">
    <h2><?= PublicUiText::e('Daten werden importiert …') ?></h2>
    <p class="hint"><?= PublicUiText::e('Die Installation ist abgeschlossen. Ihre Daten werden jetzt importiert — bitte dieses Fenster geöffnet lassen.') ?></p>

    <div class="dg-install-sync" data-install-sync-panel aria-live="polite">
        <div class="dg-install-sync__bar" aria-hidden="true">
            <span class="dg-install-sync__bar-fill" data-install-sync-bar style="width:8%"></span>
        </div>
        <ol class="dg-install-sync__steps" data-install-sync-steps>
            <?php foreach ($importJobs as $job): ?>
            <li class="dg-install-sync__step" data-job="<?= htmlspecialchars((string) ($job['type'] ?? '')) ?>">
                <?= htmlspecialchars((string) ($job['label'] ?? 'Import')) ?>
            </li>
            <?php endforeach; ?>
            <li class="dg-install-sync__step" data-job="done"><?= PublicUiText::e('Abschluss') ?></li>
        </ol>
        <p class="dg-install-sync__status" data-install-sync-status><?= PublicUiText::e('Import wird vorbereitet …') ?></p>
        <p class="dg-install-sync__error" data-install-sync-error hidden></p>
    </div>
</div>

<div class="card" id="install-success-panel" hidden>
    <div class="success" style="border:none;background:transparent;padding:0">
        <h2><?= PublicUiText::e('Installation erfolgreich!') ?></h2>
        <p style="margin-bottom:1rem"><?= PublicUiText::e('Einladungen wurden an folgende E-Mail-Adressen gesendet:') ?></p>
        <?php foreach ($wizard['invited'] ?? [] as $inv): ?>
        <p><strong><?= htmlspecialchars($inv['name']) ?></strong> – <?= htmlspecialchars($inv['email']) ?></p>
        <?php endforeach; ?>
        <?php if ($installSuccessShowCrm): ?>
        <div class="hint-box" style="text-align:left;margin-top:1.5rem">
            <h3><?= htmlspecialchars($installCrmTexts['success_title']) ?></h3>
            <p><?= htmlspecialchars($installCrmTexts['success_body']) ?></p>
            <?php if ($installSuccessLoginUrl !== ''): ?>
            <p>Anmeldung: <a href="<?= htmlspecialchars($installSuccessLoginUrl) ?>"><code><?= htmlspecialchars($installSuccessLoginUrl) ?></code></a></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <p style="margin-top:1rem"><a href="/login" class="btn"><?= PublicUiText::e('Zum Login') ?></a></p>
    </div>
</div>
<script>
window.dgScriptMap = <?= json_encode(ScriptUiText::jsMap(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
</script>
<script src="/assets/js/ui-script-text.js"></script>
<script src="/assets/js/install-import.js" defer></script>

<?php elseif ($done): ?>
<div class="success">
    <h2><?= PublicUiText::e('Installation erfolgreich!') ?></h2>
    <p style="margin-bottom:1rem"><?= PublicUiText::e('Einladungen wurden an folgende E-Mail-Adressen gesendet:') ?></p>
    <?php foreach ($wizard['invited'] ?? [] as $inv): ?>
    <p><strong><?= htmlspecialchars($inv['name']) ?></strong> – <?= htmlspecialchars($inv['email']) ?></p>
    <?php endforeach; ?>
    <p style="margin-top:1rem;font-size:.85rem;color:#64748b"><?= PublicUiText::e('Jeder eingeladene Benutzer erhält eine E-Mail mit einem Bestätigungslink. Nach Klick auf den Link wird ein Passwort vergeben und das Konto aktiviert.') ?></p>

    <?php if ($installSuccessShowCrm): ?>
    <div class="hint-box" style="text-align:left;margin-top:1.5rem">
        <h3><?= htmlspecialchars($installCrmTexts['success_title']) ?></h3>
        <p><?= htmlspecialchars($installCrmTexts['success_body']) ?></p>
        <?php if ($installSuccessHost !== ''): ?>
        <p>CRM-Adresse: <code><?= htmlspecialchars($installSuccessHost) ?></code></p>
        <?php endif; ?>
        <?php if ($installSuccessLoginUrl !== ''): ?>
        <p>Anmeldung: <a href="<?= htmlspecialchars($installSuccessLoginUrl) ?>"><code><?= htmlspecialchars($installSuccessLoginUrl) ?></code></a></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="hint-box" style="text-align:left;margin-top:1.5rem">
        <h3><?= PublicUiText::e('Ihre Website') ?></h3>
        <p><?= PublicUiText::e('Impressum, Datenschutz, AGB, Startseite und Kontaktformular wurden automatisch angelegt.') ?></p>
        <p><?= PublicUiText::e('Die öffentliche Website ist im Wartungsmodus – Besucher sehen eine Aufbau-Seite, bis Sie im CRM unter Website → Seiten den Wartungsmodus ausschalten.') ?></p>
        <p style="font-size:.85rem;color:#64748b"><?= PublicUiText::e('Rechtstexte sind Generator-Entwürfe. Bitte prüfen und bei Bedarf anpassen.') ?></p>
    </div>

    <?php if (!empty($wizard['hints'])): ?>
    <div class="hint-box" style="text-align:left;margin-top:1.5rem">
        <h3><?= PublicUiText::e('Fehlende Angaben – bitte später ergänzen') ?></h3>
        <?php foreach ($wizard['hints'] as $h): ?>
        <p><strong><?= htmlspecialchars($h['field']) ?>:</strong> <?= $h['text'] ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <p style="margin-top:1.5rem"><a href="/login" class="btn"><?= PublicUiText::e('Zum Login') ?></a></p>
</div>

<?php elseif ($step === 1): ?>

<div class="card">
<h2><?= PublicUiText::e('Systemprüfung') ?></h2>
<?php foreach ($checks as $label => $ok): ?>
<div class="check">
    <span class="<?= $ok ? 'ok' : 'fail' ?>"><?= $ok ? '&#10003;' : '&#10007;' ?></span>
    <?= htmlspecialchars($label) ?>
</div>
<?php endforeach; ?>
</div>

<form method="post" class="card">
<input type="hidden" name="step" value="1">
<?php if ($installSharedCore): ?>
<h2><?= PublicUiText::e('Datenbank') ?></h2>
<input type="hidden" name="use_existing_db" value="1">
<?php if ($preparedDbUi !== null): ?>
<input type="hidden" name="use_prepared_db" value="1">
<p class="hint">Die Datenbank ist bereits vorbereitet. Sie müssen keine Zugangsdaten eingeben — vorhandene CRM-Tabellen werden bei Bedarf aktualisiert.</p>
<p class="hint">Datenbank: <code><?= htmlspecialchars($preparedDbUi['database']) ?></code></p>
<?php else: ?>
<p class="hint">Die Datenbank wird vom Hosting vorbereitet. Tragen Sie Name und Passwort der bestehenden Datenbank ein — es wird keine neue Datenbank über einen Hosting-API-Zugang angelegt.</p>
<div id="existing-db" style="margin-top:12px;">
    <label for="existing_db_name">Datenbankname *</label>
    <input type="text" id="existing_db_name" name="existing_db_name" placeholder="dg_beispiel_de" required
           value="<?= htmlspecialchars($wizard['db']['existing_db_name'] ?? '') ?>">
    <label for="existing_db_pass">Datenbank-Passwort *</label>
    <input type="password" id="existing_db_pass" name="existing_db_pass" required
           value="<?= htmlspecialchars($wizard['db']['existing_db_pass'] ?? '') ?>">
    <p class="hint">Benutzername entspricht dem Datenbanknamen. Vorhandene CRM-Tabellen werden aktualisiert.</p>
</div>
<?php endif; ?>
<?php elseif ($kasHidden): ?>
<h2><?= PublicUiText::e('Datenbank') ?></h2>
<p class="hint">Die Datenbank wird im Hintergrund über Ihr Hosting eingerichtet. Sie brauchen keine Server-Zugangsdaten.</p>
<label>
    <input type="radio" name="use_existing_db" value="0" <?= !$dbUseExistingDefault ? 'checked' : '' ?>
           onchange="document.getElementById('existing-db').style.display='none'">
    Neue Datenbank automatisch erstellen
</label>
<label>
    <input type="radio" name="use_existing_db" value="1" <?= $dbUseExistingDefault ? 'checked' : '' ?>
           onchange="document.getElementById('existing-db').style.display='block'">
    Bestehende Datenbank verwenden
</label>
<div id="existing-db" style="<?= $dbUseExistingDefault ? '' : 'display:none;' ?> margin-top:12px;">
    <label for="existing_db_name">Datenbankname</label>
    <input type="text" id="existing_db_name" name="existing_db_name" placeholder="d047f810"
           value="<?= htmlspecialchars($wizard['db']['existing_db_name'] ?? '') ?>">
    <label for="existing_db_pass">Datenbank-Passwort</label>
    <input type="password" id="existing_db_pass" name="existing_db_pass"
           value="<?= htmlspecialchars($wizard['db']['existing_db_pass'] ?? '') ?>">
    <p class="hint">Die bestehende Datenbank wird weiterverwendet. Vorhandene CRM-Tabellen werden aktualisiert.</p>
</div>
<?php else: ?>
<h2>Datenbank (KAS-API)</h2>
<p class="hint">Legacy Full-Tree: Die Datenbank kann über die All-Inkl KAS-API erstellt werden. Neue Instanzen nutzen den Shared-Core-Weg mit vorbereiteter Datenbank.</p>

<label for="kas_login">KAS-Login *</label>
<input type="text" id="kas_login" name="kas_login" value="<?= htmlspecialchars($wizard['db']['kas_login'] ?? '') ?>" required>
<p class="hint">Ihr All-Inkl Benutzername (z.B. w0217246)</p>

<label for="kas_pass">KAS-Passwort *</label>
<input type="password" id="kas_pass" name="kas_pass" required>
<p class="hint">Für Kundeninstallationen hinterlegt der Anbieter <code>config/kas.local.php</code> — dann entfallen diese Felder.</p>

<h2 style="margin-top:24px;">Datenbank</h2>
<label>
    <input type="radio" name="use_existing_db" value="0" <?= !$dbUseExistingDefault ? 'checked' : '' ?>
           onchange="document.getElementById('existing-db').style.display='none'">
    Neue Datenbank automatisch erstellen
</label>
<label>
    <input type="radio" name="use_existing_db" value="1" <?= $dbUseExistingDefault ? 'checked' : '' ?>
           onchange="document.getElementById('existing-db').style.display='block'">
    Bestehende Datenbank verwenden
</label>
<div id="existing-db" style="<?= $dbUseExistingDefault ? '' : 'display:none;' ?> margin-top:12px;">
    <label for="existing_db_name">Datenbankname</label>
    <input type="text" id="existing_db_name" name="existing_db_name" placeholder="d047f810"
           value="<?= htmlspecialchars($wizard['db']['existing_db_name'] ?? '') ?>">
    <label for="existing_db_pass">Datenbank-Passwort</label>
    <input type="password" id="existing_db_pass" name="existing_db_pass"
           value="<?= htmlspecialchars($wizard['db']['existing_db_pass'] ?? '') ?>">
    <p class="hint">Die bestehende Datenbank wird weiterverwendet. Vorhandene CRM-Tabellen werden aktualisiert.</p>
</div>
<?php endif; ?>

<h2 style="margin-top:24px;">E-Mail-Versand</h2>
<p class="hint">Damit das CRM E-Mails senden kann (Aktivierung, Passwort-Reset, Benachrichtigungen). Das Postfach muss bei Ihrem Hosting bereits existieren.</p>

<label>
    <input type="checkbox" name="smtp_later" id="smtp_later" value="1" <?= $smtpLaterChecked ? 'checked' : '' ?>
           onchange="var box=document.getElementById('smtp-fields'); if(box){box.style.display=this.checked?'none':'block';} var req=box?box.querySelectorAll('[data-smtp-req]'):[]; for(var i=0;i&lt;req.length;i++){req[i].required=!this.checked;}">
    E-Mail-Versand später einrichten
</label>
<p class="hint">Sie können SMTP auch nach der Installation unter Einstellungen → E-Mail hinterlegen.</p>

<div id="smtp-fields" style="<?= $smtpLaterChecked ? 'display:none;' : '' ?> margin-top:12px;">
    <label for="smtp_host">SMTP-Host *</label>
    <input type="text" id="smtp_host" name="smtp_host" data-smtp-req
           placeholder="<?= htmlspecialchars($smtpDefaults['host_placeholder']) ?>"
           value="<?= htmlspecialchars($smtpHostValue) ?>"
           <?= $smtpLaterChecked ? '' : 'required' ?> autocomplete="off" autocapitalize="off">
    <p class="hint">Frei wählbar: SMTP-Server Ihres Hostings oder Mailservers<?= $installSharedCore ? '' : ' (bei All-Inkl oft Login.kasserver.com als Vorschlag)' ?>.</p>

    <label for="smtp_port">Port</label>
    <input type="number" id="smtp_port" name="smtp_port" min="1" max="65535"
           value="<?= (int) $smtpPortValue ?>" autocomplete="off">

    <label for="smtp_encryption">Verschlüsselung</label>
    <select id="smtp_encryption" name="smtp_encryption" autocomplete="off">
        <option value="tls" <?= $smtpEncValue === 'tls' ? 'selected' : '' ?>>STARTTLS (üblich Port 587)</option>
        <option value="ssl" <?= $smtpEncValue === 'ssl' ? 'selected' : '' ?>>SSL (üblich Port 465)</option>
        <option value="" <?= $smtpEncValue === '' ? 'selected' : '' ?>>Keine (nur intern)</option>
    </select>

    <label for="smtp_email">Absender-E-Mail *</label>
    <input type="email" id="smtp_email" name="smtp_email" data-smtp-req
           placeholder="info@kundenname.de"
           value="<?= htmlspecialchars($smtpEmailValue) ?>"
           <?= $smtpLaterChecked ? '' : 'required' ?>>
    <p class="hint">Muss als Postfach bei Ihrem Hosting existieren (z. B. info@ihre-domain.de).</p>

    <label for="smtp_password">E-Mail-Passwort *</label>
    <input type="password" id="smtp_password" name="smtp_password" data-smtp-req
           value="<?= htmlspecialchars($smtpPasswordValue) ?>"
           <?= $smtpLaterChecked ? '' : 'required' ?>>
    <p class="hint">Das Passwort dieses E-Mail-Postfachs<?= $showKasUi ? ' (nicht das KAS-Passwort)' : '' ?>.</p>
</div>

<div class="nav-buttons">
    <button type="submit" class="btn" <?= $allPassed ? '' : 'disabled' ?>><?= PublicUiText::e('Weiter →') ?></button>
</div>
</form>

<?php elseif ($step === 2): ?>

<form method="post" class="card">
<input type="hidden" name="step" value="2">
<h2>Bestehende Website & E-Mail</h2>

<p>Haben Sie bereits eine Webadresse (Domain) oder geschäftliche E-Mail-Adressen?</p>

<fieldset>
<legend>Webadresse</legend>

<label>
    <input type="radio" name="has_domain" value="0" <?= empty($wizard['migration']['has_domain']) ? 'checked' : '' ?>
           onchange="document.getElementById('domain-details').style.display='none';document.getElementById('auto-crm-details').style.display='block';document.getElementById('auto-crm-confirm').required=true">
    <?= htmlspecialchars($installCrmTexts['radio_label']) ?>
</label>

<label>
    <input type="radio" name="has_domain" value="1" <?= !empty($wizard['migration']['has_domain']) ? 'checked' : '' ?>
           onchange="document.getElementById('domain-details').style.display='block';document.getElementById('auto-crm-details').style.display='none';document.getElementById('auto-crm-confirm').required=false;document.getElementById('auto-crm-confirm').checked=false">
    Ja, ich habe bereits eine Domain
</label>

<div id="auto-crm-details" style="<?= empty($wizard['migration']['has_domain']) ? '' : 'display:none;' ?> margin-top:12px;">
    <div class="hint-box" style="text-align:left;margin:0 0 12px">
        <h3 style="margin-top:0"><?= htmlspecialchars($installCrmTexts['info_title']) ?></h3>
        <p><?= htmlspecialchars($installCrmTexts['info_body']) ?></p>
        <?php if ($installCrmTexts['auto_host']): ?>
        <p>CRM-Adresse: <code><?= htmlspecialchars($installCrmTexts['host']) ?></code></p>
        <p>Anmeldung: <code><?= htmlspecialchars($installCrmTexts['login_url']) ?></code></p>
        <?php else: ?>
        <p>Beispieladresse: <code><?= htmlspecialchars($installCrmTexts['example_host']) ?></code></p>
        <?php endif; ?>
        <p style="font-size:.85rem;color:#64748b;margin-bottom:0">Das ist keine eigene Website-Domain und kein Domainkauf — nur die Adresse Ihres CRM bei uns.</p>
    </div>
    <label style="margin-top:8px;">
        <input type="checkbox" id="auto-crm-confirm" name="auto_crm_confirm" value="1"
               <?= !empty($wizard['migration']['auto_crm_confirm']) ? 'checked' : '' ?>
               <?= empty($wizard['migration']['has_domain']) ? 'required' : '' ?>>
        <?= htmlspecialchars($installCrmTexts['confirm_label']) ?>
    </label>
</div>

<div id="domain-details" style="<?= empty($wizard['migration']['has_domain']) ? 'display:none' : '' ?>; margin-top:12px;">
    <label>Aktuelle Domain
        <input type="text" name="existing_domain" placeholder="beispiel.de"
               value="<?= htmlspecialchars($wizard['migration']['existing_domain'] ?? '') ?>">
    </label>

    <label style="margin-top:8px;">
        <input type="checkbox" name="domain_transfer" value="1" <?= !empty($wizard['migration']['domain_transfer']) ? 'checked' : '' ?>>
        Domain zum neuen Hosting transferieren
    </label>
    <small>Alternativ: Domain beim bisherigen Provider belassen und nur DNS/Nameserver anpassen.</small>

    <?php
    $mig = $wizard['migration'] ?? [];
    $migProvider = trim((string) ($mig['provider'] ?? ''));
    if ($migProvider !== '' && $migProvider !== 'unbekannt') {
        echo '<div class="alert" style="margin-top:8px;">';
        echo '<strong>Erkannter Provider:</strong> ' . htmlspecialchars($migProvider);
        if (DomainMigrationService::isAllInklProvider($migProvider)) {
            echo ' — Die Domain ist bereits bei All-Inkl, kein Transfer notwendig.';
        }
        echo '</div>';
    }
    ?>
</div>
</fieldset>

<fieldset style="margin-top:16px;">
<legend>Geschäftliche E-Mail</legend>

<label>
    <input type="radio" name="has_email" value="0" <?= empty($wizard['migration']['has_email']) ? 'checked' : '' ?>
           onchange="document.getElementById('email-details').style.display='none'">
    Nein, ich richte neue E-Mail-Adressen ein
</label>

<label>
    <input type="radio" name="has_email" value="1" <?= !empty($wizard['migration']['has_email']) ? 'checked' : '' ?>
           onchange="document.getElementById('email-details').style.display='block'">
    Ja, ich habe bestehende E-Mail-Adressen
</label>

<div id="email-details" style="<?= empty($wizard['migration']['has_email']) ? 'display:none' : '' ?>; margin-top:12px;">
    <label>E-Mail-Adressen (eine pro Zeile)
        <textarea name="email_addresses" rows="3" placeholder="info@beispiel.de&#10;kontakt@beispiel.de"><?= htmlspecialchars($wizard['migration']['email_addresses'] ?? '') ?></textarea>
    </label>

    <label style="margin-top:8px;">
        <input type="checkbox" name="email_migrate" value="1" <?= !empty($wizard['migration']['email_migrate']) ? 'checked' : '' ?>
               onchange="document.getElementById('imap-details').style.display=this.checked?'block':'none'">
        Bestehende E-Mails zum neuen Server übertragen
    </label>

    <div id="imap-details" style="<?= empty($wizard['migration']['email_migrate']) ? 'display:none' : '' ?>; margin-top:12px; padding:12px; background:#f8f8f8; border-radius:6px;">
        <p><strong>IMAP-Zugangsdaten des alten Providers</strong></p>
        <label>IMAP-Server
            <input type="text" name="old_imap_host" placeholder="imap.alterprovider.de"
                   value="<?= htmlspecialchars($wizard['migration']['old_imap_host'] ?? '') ?>">
        </label>
        <label>Benutzername
            <input type="text" name="old_imap_user" placeholder="info@beispiel.de"
                   value="<?= htmlspecialchars($wizard['migration']['old_imap_user'] ?? '') ?>">
        </label>
        <label>Passwort
            <input type="password" name="old_imap_pass">
        </label>
        <small>Die Zugangsdaten finden Sie in Ihrem E-Mail-Programm oder beim alten Provider.</small>
    </div>
</div>
</fieldset>

<?php
$mig = $wizard['migration'] ?? [];
$hasDomain = !empty($mig['has_domain']);
$transfer = !empty($mig['domain_transfer']);
$hasEmail = !empty($mig['has_email']);
$emailMigrate = !empty($mig['email_migrate']);
$migProvider = trim((string) ($mig['provider'] ?? ''));

if ($hasDomain || $hasEmail) {
    echo '<div style="margin-top:20px; padding:16px; background:#f0f7ff; border:1px solid #cde; border-radius:6px;">';
    echo '<h3 style="margin:0 0 8px;">Umzugsplan</h3>';
    echo '<p style="margin:0 0 12px;font-size:.9rem;color:#475569;">Schritte für DNS bzw. Domain-Transfer und E-Mail — abhängig von Ihrer bisherigen Domain und Ihrem Anbieter.</p>';

    if ($hasDomain) {
        $steps = DomainMigrationService::domainMigrationSteps($migProvider, $transfer);
        echo '<h4>Domain</h4><ol>';
        foreach ($steps as $s) {
            $tag = $s['automated'] ? '<span style="color:#090;font-size:0.85em;">(automatisch)</span>' : '<span style="color:#c60;font-size:0.85em;">(manuell erforderlich)</span>';
            echo '<li><strong>' . htmlspecialchars((string) $s['title']) . '</strong> ' . $tag
                . '<br><small>' . htmlspecialchars((string) $s['description']) . '</small></li>';
        }
        echo '</ol>';
    }

    if ($hasEmail) {
        $emailSteps = DomainMigrationService::emailMigrationSteps($emailMigrate, $migProvider);
        echo '<h4>E-Mail</h4><ol>';
        foreach ($emailSteps as $s) {
            $tag = $s['automated'] ? '<span style="color:#090;font-size:0.85em;">(automatisch)</span>' : '<span style="color:#c60;font-size:0.85em;">(manuell erforderlich)</span>';
            echo '<li><strong>' . htmlspecialchars((string) $s['title']) . '</strong> ' . $tag
                . '<br><small>' . htmlspecialchars((string) $s['description']) . '</small></li>';
        }
        echo '</ol>';
    }
    echo '</div>';
}
?>

<div style="margin-top:16px; display:flex; gap:8px;">
    <button type="submit" class="btn"><?= PublicUiText::e('Weiter →') ?></button>
</div>
</form>

<?php elseif ($step === 3): ?>

<form method="post" class="card">
<input type="hidden" name="step" value="3">
<h2>Firmendaten</h2>

<label>Firmenname *</label>
<input type="text" name="company_name" value="<?= htmlspecialchars($wizard['company']['name'] ?? '') ?>" required>

<label>Offizieller Name (falls abweichend)</label>
<input type="text" name="legal_name" value="<?= htmlspecialchars($wizard['company']['legal_name'] ?? '') ?>" placeholder="z.B. Kontur Cosmetics GmbH">
<p class="hint">Wie im Handelsregister eingetragen</p>

<label>Rechtsform *</label>
<select name="company_type" required>
    <option value="">– bitte wählen –</option>
    <?php foreach ($companyTypes as $key => $label): ?>
    <option value="<?= $key ?>" <?= ($wizard['company']['company_type'] ?? '') === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
    <?php endforeach; ?>
</select>

<label>Geschäftsart *</label>
<div class="checkbox-group">
<?php foreach ($businessKinds as $key => $label): ?>
    <label><input type="checkbox" name="business_kind[]" value="<?= $key ?>" <?= in_array($key, $wizard['company']['business_kind'] ?? []) ? 'checked' : '' ?>> <?= htmlspecialchars($label) ?></label>
<?php endforeach; ?>
</div>

<label>Branche</label>
<input type="text" name="industry" value="<?= htmlspecialchars($wizard['company']['industry'] ?? '') ?>" placeholder="z.B. Kosmetik, Handwerk, IT">

<h2>Adresse</h2>
<label>Straße + Hausnummer *</label>
<input type="text" name="street" value="<?= htmlspecialchars($wizard['company']['street'] ?? '') ?>" required>

<div style="display:grid;grid-template-columns:120px 1fr;gap:.5rem">
    <div>
        <label>PLZ *</label>
        <input type="text" name="postal" value="<?= htmlspecialchars($wizard['company']['postal'] ?? '') ?>" required>
    </div>
    <div>
        <label>Ort *</label>
        <input type="text" name="city" value="<?= htmlspecialchars($wizard['company']['city'] ?? '') ?>" required>
    </div>
</div>

<label>Land</label>
<input type="text" name="country" value="<?= htmlspecialchars($wizard['company']['country'] ?? 'DE') ?>">

<h2>Kontakt</h2>
<label>E-Mail *</label>
<input type="email" name="company_email" value="<?= htmlspecialchars($wizard['company']['email'] ?? '') ?>" required>

<label>Telefon</label>
<input type="tel" name="company_phone" value="<?= htmlspecialchars($wizard['company']['phone'] ?? '') ?>">

<div class="nav-buttons">
    <a href="?step=1" class="btn btn-secondary"><?= PublicUiText::e('← Zurück') ?></a>
    <button type="submit" class="btn"><?= PublicUiText::e('Weiter →') ?></button>
</div>
</form>

<?php elseif ($step === 4): ?>

<form method="post" class="card">
<input type="hidden" name="step" value="4">

<h2>Inhaber / Geschäftsführer</h2>
<p class="hint">Mindestens eine Person ist erforderlich (Impressumspflicht). Diese Personen werden automatisch als Kontakte angelegt. CRM-Login nur, wenn dieselbe Person auch unter „Benutzer“ eingeladen wird.</p>

<div id="owners">
<?php
$owners = $wizard['legal']['owners'] ?? [['name' => '', 'role' => '']];
if (empty($owners)) { $owners = [['name' => '', 'role' => '']]; }
foreach ($owners as $i => $o):
?>
<div class="owner-row">
    <div>
        <label>Name *</label>
        <input type="text" name="owner_name[]" value="<?= htmlspecialchars($o['name']) ?>" placeholder="Vor- und Nachname">
    </div>
    <div>
        <label>Funktion</label>
        <input type="text" name="owner_role[]" value="<?= htmlspecialchars($o['role']) ?>" placeholder="z.B. Geschäftsführer, Inhaber">
    </div>
    <button type="button" class="remove-btn" onclick="this.closest('.owner-row').remove()" title="Entfernen">×</button>
</div>
<?php endforeach; ?>
</div>
<button type="button" class="add-btn" onclick="addOwner()">+ Weiteren Inhaber hinzufügen</button>

<h2>Steuerdaten</h2>

<label>Steuernummer</label>
<input type="text" name="tax_number" value="<?= htmlspecialchars($wizard['legal']['tax_number'] ?? '') ?>" placeholder="z.B. 12/345/67890">
<p class="hint">Falls noch nicht vorhanden: wird beim Finanzamt Ihres Betriebssitzes beantragt</p>

<label>USt-IdNr.</label>
<input type="text" name="vat_id" value="<?= htmlspecialchars($wizard['legal']['vat_id'] ?? '') ?>" placeholder="z.B. DE123456789">
<p class="hint">Pflicht bei innergemeinschaftlichem Handel. Beantragung: <a href="https://www.bzst.de" target="_blank">www.bzst.de</a></p>

<label>Steuerliche Identifikationsnummer (Steuer-ID)</label>
<input type="text" name="tax_id" value="<?= htmlspecialchars($wizard['legal']['tax_id'] ?? '') ?>" placeholder="11-stellige Nummer">
<p class="hint">Wird automatisch vom BZSt zugewiesen. Falls nicht vorhanden: <a href="https://www.bzst.de/DE/Privatpersonen/SteuerlicheIdentifikationsnummer/steuerlicheidentifikationsnummer_node.html" target="_blank">erneut anfordern</a></p>

<h2>Handelsregister</h2>
<p class="hint">Nur für eingetragene Gesellschaften (GmbH, UG, AG, e.K., etc.)</p>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem">
    <div>
        <label>Registergericht</label>
        <input type="text" name="register_court" value="<?= htmlspecialchars($wizard['legal']['register_court'] ?? '') ?>" placeholder="z.B. Amtsgericht Köln">
    </div>
    <div>
        <label>Registernummer</label>
        <input type="text" name="register_number" value="<?= htmlspecialchars($wizard['legal']['register_number'] ?? '') ?>" placeholder="z.B. HRB 12345">
    </div>
</div>

<h2>Aufsichtsbehörde / Kammer</h2>
<p class="hint">Pflicht für Freiberufler mit Kammerzugehörigkeit (Ärzte, Anwälte, Steuerberater etc.)</p>

<label>Zuständige Kammer / Aufsichtsbehörde</label>
<input type="text" name="authority_name" value="<?= htmlspecialchars($wizard['legal']['authority_name'] ?? '') ?>" placeholder="z.B. Ärztekammer Nordrhein">

<label>Website der Aufsichtsbehörde</label>
<input type="text" name="authority_url" value="<?= htmlspecialchars($wizard['legal']['authority_url'] ?? '') ?>" placeholder="https://...">

<label>Berufsbezeichnung</label>
<input type="text" name="job_title" value="<?= htmlspecialchars($wizard['legal']['job_title'] ?? '') ?>" placeholder="z.B. Rechtsanwalt, Arzt">

<label>Berufsbezeichnung verliehen in</label>
<input type="text" name="job_title_country" value="<?= htmlspecialchars($wizard['legal']['job_title_country'] ?? 'Deutschland') ?>">

<label>Berufsrechtliche Regelung / Kammer-Website</label>
<input type="text" name="chamber_name" value="<?= htmlspecialchars($wizard['legal']['chamber_name'] ?? '') ?>" placeholder="z.B. BRAO, StBerG – www.brak.de">

<div class="nav-buttons">
    <a href="?step=2" class="btn btn-secondary"><?= PublicUiText::e('← Zurück') ?></a>
    <button type="submit" class="btn"><?= PublicUiText::e('Weiter →') ?></button>
</div>
</form>

<script>
function addOwner(){
    const c=document.getElementById('owners');
    const row=document.createElement('div');row.className='owner-row';
    row.innerHTML='<div><label>Name *</label><input type="text" name="owner_name[]" placeholder="Vor- und Nachname"></div>'
        +'<div><label>Funktion</label><input type="text" name="owner_role[]" placeholder="z.B. Geschäftsführer"></div>'
        +'<button type="button" class="remove-btn" onclick="this.closest(\'.owner-row\').remove()" title="Entfernen">×</button>';
    c.appendChild(row);
}
</script>

<?php elseif ($step === 5): ?>

<form method="post" enctype="multipart/form-data" class="card">
<input type="hidden" name="step" value="5">
<h2>Bestehende Daten importieren (optional)</h2>
<p class="hint"><strong>Nichts zu importieren?</strong> Lassen Sie alle Häkchen weg und klicken Sie auf <strong>Weiter</strong> — der Import ist freiwillig.</p>
<p class="hint">Sonst: Dateien aus dem bisherigen Programm hochladen (meist Excel .xlsx). Spalten werden automatisch erkannt.</p>

<?php
$importSources = InstallImportSourcePresets::all();
$tabularAccept = InstallImportSourcePresets::tabularAcceptAttribute();
?>
<?php foreach (InstallImportQueue::TYPES as $type => $meta): ?>
<?php
$checked = !empty($wizard['import']['enabled'][$type]);
$selectedSource = InstallImportSourcePresets::normalize($wizard['import']['sources'][$type] ?? 'excel');
?>
<div class="import-block" data-import-block="<?= htmlspecialchars($type) ?>">
    <div class="import-block__head">
        <label style="margin:0">
            <input type="checkbox" name="import_<?= htmlspecialchars($type) ?>" value="1" <?= $checked ? 'checked' : '' ?>
                   data-import-toggle="<?= htmlspecialchars($type) ?>">
            <strong><?= htmlspecialchars($meta['label']) ?></strong><br>
            <span style="font-weight:400;color:#64748b;font-size:.8rem"><?= htmlspecialchars($meta['description']) ?></span>
        </label>
        <?php if ($type !== InstallImportQueue::TYPE_VOUCHERS && InstallImportQueue::templateDownload($type) !== null): ?>
        <a class="btn-link" href="?action=import-template&amp;type=<?= urlencode($type) ?>">Beispiel-Vorlage</a>
        <?php endif; ?>
    </div>
    <div class="import-block__file" data-import-file="<?= htmlspecialchars($type) ?>" <?= $checked ? '' : 'hidden' ?>>
        <?php if ($type !== InstallImportQueue::TYPE_WEBSITE): ?>
        <div class="import-block__source">
            <label>Aus welchem Programm stammen die Daten?</label>
            <select name="import_source[<?= htmlspecialchars($type) ?>]" data-import-source="<?= htmlspecialchars($type) ?>">
                <?php foreach ($importSources as $sourceKey => $sourceMeta): ?>
                <option value="<?= htmlspecialchars($sourceKey) ?>" <?= $selectedSource === $sourceKey ? 'selected' : '' ?>>
                    <?= htmlspecialchars($sourceMeta['label']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <div class="import-source-hint" data-import-hint="<?= htmlspecialchars($type) ?>">
                <strong>So geht's:</strong>
                <span data-import-hint-text><?= htmlspecialchars($importSources[$selectedSource]['hint']) ?></span>
                <br><span style="color:#64748b">Unterstützt: <?= htmlspecialchars($importSources[$selectedSource]['formats']) ?></span>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($type === InstallImportQueue::TYPE_VOUCHERS): ?>
        <label>Belegtabelle (CSV oder Excel) — optional</label>
        <input type="file" name="file_vouchers_table" accept="<?= htmlspecialchars(VoucherTableImportService::acceptAttribute()) ?>">
        <p class="hint">Offene Posten / Belegliste aus dem Altsystem. Wird nur zur Prüfung gespeichert — noch keine Belege angelegt. Nach dem Login unter Buchhaltung → Belege prüfen und übernehmen.</p>
        <label style="margin-top:.75rem">Belegdateien (PDF, Bilder, XML — mehrere möglich) — optional</label>
        <input type="file" name="file_vouchers[]" accept="<?= htmlspecialchars(VoucherFileStorage::acceptAttribute()) ?>" multiple>
        <p class="hint">Pro Datei entsteht ein Beleg-Entwurf mit Anhang — ohne automatische Buchung. Nach dem Login unter Buchhaltung → Belege: <?= htmlspecialchars(VoucherDraftImportService::userPhraseReviewDrafts()) ?> (Kontakt, Betrag, Konto ergänzen). Mindestens Tabelle oder Dateien wählen.</p>
        <?php elseif ($type === InstallImportQueue::TYPE_WEBSITE): ?>
        <label>Website als ZIP (HTML + Bilder) — optional</label>
        <input type="file" name="file_website" accept="<?= htmlspecialchars(WebsiteImportStagingService::acceptAttribute()) ?>">
        <p class="hint">Export oder Kopie Ihrer alten Website mit .html-Dateien. Wir legen nur Vorschläge an — nichts wird veröffentlicht, der Wartungsmodus bleibt an.</p>
        <label style="margin-top:.75rem">Oder Start-URL der öffentlichen Website — optional</label>
        <input type="url" name="website_start_url" placeholder="https://www.beispiel.de/" value="<?= htmlspecialchars((string) ($wizard['import']['website_url'] ?? '')) ?>">
        <p class="hint">Wir lesen die Startseite und wenige verknüpfte Seiten derselben Domain. Mindestens ZIP oder URL angeben. Nach dem Login unter Import-Freigabe prüfen.</p>
        <?php else: ?>
        <label>Datei hochladen</label>
        <input type="file" name="file_<?= htmlspecialchars($type) ?>" accept="<?= htmlspecialchars($type === InstallImportQueue::TYPE_ARTICLES ? $tabularAccept . ',.pdf' : $tabularAccept) ?>">
        <p class="hint">Excel (.xlsx) bevorzugt — alternativ CSV, XML oder JSON. Alte Excel-Dateien (.xls): bitte einmal als .xlsx speichern.</p>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<div class="nav-buttons">
    <a href="?step=4" class="btn btn-secondary"><?= PublicUiText::e('← Zurück') ?></a>
    <button type="submit" class="btn" name="import_skip" value="1"><?= PublicUiText::e('Ohne Import weiter →') ?></button>
    <button type="submit" class="btn btn-secondary" name="import_continue" value="1"><?= PublicUiText::e('Weiter mit Auswahl →') ?></button>
</div>
</form>

<script>
var importSourceHints = <?= json_encode(array_map(static fn (array $m): array => [
    'hint' => $m['hint'],
    'formats' => $m['formats'],
], $importSources), JSON_UNESCAPED_UNICODE) ?>;

document.querySelectorAll('[data-import-toggle]').forEach(function (el) {
    el.addEventListener('change', function () {
        var type = el.getAttribute('data-import-toggle');
        var block = document.querySelector('[data-import-file="' + type + '"]');
        var wrap = document.querySelector('[data-import-block="' + type + '"]');
        if (block) { block.hidden = !el.checked; }
        if (wrap) { wrap.classList.toggle('is-disabled', !el.checked); }
    });
});

document.querySelectorAll('[data-import-source]').forEach(function (select) {
    select.addEventListener('change', function () {
        var type = select.getAttribute('data-import-source');
        var meta = importSourceHints[select.value] || importSourceHints.other;
        var hintBox = document.querySelector('[data-import-hint="' + type + '"]');
        if (!hintBox || !meta) { return; }
        var textEl = hintBox.querySelector('[data-import-hint-text]');
        if (textEl) { textEl.textContent = meta.hint; }
        var formatLine = hintBox.querySelector('span[style]');
        if (formatLine) { formatLine.textContent = 'Unterstützt: ' + meta.formats; }
    });
});
</script>

<?php elseif ($step === 6): ?>

<?php if (!empty($wizard['hints'])): ?>
<div class="hint-box">
    <h3>Hinweise zu fehlenden Angaben</h3>
    <?php foreach ($wizard['hints'] as $h): ?>
    <p><strong><?= htmlspecialchars($h['field']) ?>:</strong> <?= $h['text'] ?></p>
    <?php endforeach; ?>
    <p style="font-size:.8rem;margin-top:.5rem;color:#92400e">Diese Daten können Sie nach der Installation in den Einstellungen ergänzen.</p>
</div>
<?php endif; ?>

<form method="post" class="card">
<input type="hidden" name="step" value="6">

<?php
$primaryUser = $wizard['users'][0] ?? ['email' => '', 'display_name' => '', 'role' => 'administrator'];
$ownerAlreadyActive = is_array($ownerMarker ?? null) && !empty($ownerMarker['email']);
?>
<?php if ($ownerAlreadyActive): ?>
<h2>Hauptbenutzer</h2>
<p class="hint">Ihr Administrator-Zugang ist bereits eingerichtet (Einladung / Passwort). Beim Abschluss wird dieser Benutzer übernommen — keine zweite Einladung.</p>
<div style="margin-bottom:1.5rem">
    <label>E-Mail des Hauptbenutzers *</label>
    <input type="email" name="user_email[]" value="<?= htmlspecialchars((string) ($primaryUser['email'] ?: ($ownerMarker['email'] ?? ''))) ?>" required readonly>
    <label>Name *</label>
    <input type="text" name="user_display_name[]" value="<?= htmlspecialchars((string) ($primaryUser['display_name'] ?: ($ownerMarker['display_name'] ?? ''))) ?>" placeholder="Vor- und Nachname" required>
    <input type="hidden" name="user_role[]" value="administrator">
</div>
<?php else: ?>
<h2>Hauptbenutzer anlegen (Pflicht)</h2>
<p class="hint">Dieser Benutzer erhält vollen Administratorzugang. Eine Einladungs-E-Mail mit Bestätigungslink wird gesendet. Gleichzeitig wird ein Mitarbeiter-Kontakt angelegt (gleicher Name = gleiche Person wie beim Inhaber).</p>
<div style="margin-bottom:1.5rem">
    <label>E-Mail des Hauptbenutzers *</label>
    <input type="email" name="user_email[]" value="<?= htmlspecialchars($primaryUser['email']) ?>" required>
    <label>Name *</label>
    <input type="text" name="user_display_name[]" value="<?= htmlspecialchars($primaryUser['display_name']) ?>" placeholder="Vor- und Nachname" required>
    <input type="hidden" name="user_role[]" value="administrator">
</div>
<?php endif; ?>

<h2><?= PublicUiText::e('Weitere Benutzer (optional)') ?></h2>
<p class="hint">Weitere Mitarbeiter können hier eingeladen oder später im CRM angelegt werden.</p>

<div id="users">
<?php
$extraUsers = array_slice($wizard['users'] ?? [], 1);
foreach ($extraUsers as $i => $u):
?>
<div class="user-row">
    <div>
        <label>E-Mail</label>
        <input type="email" name="user_email[]" value="<?= htmlspecialchars($u['email']) ?>">
    </div>
    <div>
        <label>Name</label>
        <input type="text" name="user_display_name[]" value="<?= htmlspecialchars($u['display_name']) ?>" placeholder="Vor- und Nachname">
    </div>
    <div>
        <label>Rolle</label>
        <select name="user_role[]">
        <?php foreach ($userRoles as $rk => $rl): ?>
            <option value="<?= $rk ?>" <?= ($u['role'] ?? '') === $rk ? 'selected' : '' ?>><?= htmlspecialchars($rl) ?></option>
        <?php endforeach; ?>
        </select>
    </div>
    <button type="button" class="remove-btn" onclick="this.closest('.user-row').remove()" title="Entfernen">×</button>
</div>
<?php endforeach; ?>
</div>
<button type="button" class="add-btn" onclick="addUser()">+ Weiteren Benutzer hinzufügen</button>

<div class="nav-buttons">
    <a href="?step=5" class="btn btn-secondary"><?= PublicUiText::e('← Zurück') ?></a>
    <button type="submit" class="btn"><?= PublicUiText::e('Installation abschließen') ?></button>
</div>
</form>

<script>
function addUser(){
    const c=document.getElementById('users');
    const row=document.createElement('div');row.className='user-row';
    row.innerHTML='<div><label>E-Mail *</label><input type="email" name="user_email[]" required></div>'
        +'<div><label>Name</label><input type="text" name="user_display_name[]" placeholder="Vor- und Nachname"></div>'
        +'<div><label>Rolle</label><select name="user_role[]">'
        <?php foreach ($userRoles as $rk => $rl): ?>+'<option value="<?= $rk ?>"><?= htmlspecialchars($rl) ?></option>'<?php endforeach; ?>
        +'</select></div>'
        +'<button type="button" class="remove-btn" onclick="this.closest(\'.user-row\').remove()" title="Entfernen">×</button>';
    c.appendChild(row);
}
</script>

<?php endif; ?>

</div>
</body>
</html>
